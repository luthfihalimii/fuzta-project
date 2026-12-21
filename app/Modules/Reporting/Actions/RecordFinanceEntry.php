<?php

namespace App\Modules\Reporting\Actions;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Actions\RecordStockMovement;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Reporting\Models\FinanceEntry;
use App\Modules\Shifts\Models\CashMovement;
use Brick\Math\BigInteger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RecordFinanceEntry
{
    public function __construct(private RecordStockMovement $move, private WriteAuditLog $audit) {}

    /** @param array<string,mixed> $data */
    public function __invoke(User $actor, array $data): FinanceEntry
    {
        $branch = (int) $data['branch_id'];
        abort_unless($actor->is_active && $actor->isOwner() && $actor->hasBranchAccess($branch), 403);
        $photo = $data['photo'] ?? null;
        unset($data['photo']);
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $branch, $data, $photo, &$path) {
                Branch::query()->where('is_active', true)->lockForUpdate()->findOrFail($branch);
                $kind = $data['kind'];
                $key = ['branch_id' => $branch, 'kind' => $kind, 'reference' => $data['reference']];
                $fingerprint = hash('sha256', json_encode([$actor->id, $data, $photo ? hash_file('sha256', $photo->getPathname()) : null], JSON_THROW_ON_ERROR));
                $existing = FinanceEntry::query()->where($key)->first();
                if ($existing) {
                    if ($existing->fingerprint !== $fingerprint) {
                        throw ValidationException::withMessages(['reference' => 'Referensi sudah digunakan dengan rincian berbeda.']);
                    }

                    return $existing;
                }

                $amount = (int) ($data['amount'] ?? 0);
                $date = $data['posted_on'];
                $purchase = null;
                if ($kind !== 'expense') {
                    $purchase = Purchase::query()->where('branch_id', $branch)->lockForUpdate()->findOrFail((int) $data['purchase_id']);
                    if ($date < $purchase->received_at->toDateString()) {
                        throw ValidationException::withMessages(['posted_on' => 'Tanggal sebelum penerimaan.']);
                    }
                    $entries = FinanceEntry::query()->where('purchase_id', $purchase->id)->get();
                    $invoice = $entries->firstWhere('kind', 'invoice');
                    if ($kind === 'invoice') {
                        if ($invoice || $data['due_on'] < $purchase->received_at->toDateString()) {
                            throw ValidationException::withMessages(['due_on' => 'Faktur sudah tercatat atau jatuh tempo sebelum penerimaan.']);
                        }
                        $amount = $purchase->total;
                        $date = $purchase->received_at->toDateString();
                    } elseif ($kind !== 'photo') {
                        if (! $invoice) {
                            throw ValidationException::withMessages(['purchase_id' => 'Konfirmasi faktur terlebih dahulu.']);
                        }
                        $balance = $purchase->total - $entries->whereIn('kind', ['payment', 'return'])->sum('amount') + $entries->where('kind', 'credit')->sum('amount');
                        if ($kind === 'return') {
                            $amount = $this->returnGoods($actor, $purchase, $data);
                        } elseif ($amount > ($kind === 'payment' ? $balance : -$balance)) {
                            throw ValidationException::withMessages(['amount' => 'Nominal melebihi saldo utang atau kredit pemasok.']);
                        }
                    }
                }

                if (isset($data['cash_movement_id'])) {
                    $cash = CashMovement::query()->whereHas('shift', fn ($q) => $q->where('branch_id', $branch))->where('direction', 'out')
                        ->lockForUpdate()->findOrFail((int) $data['cash_movement_id']);
                    if ($cash->amount !== $amount || $cash->created_at?->copy()->setTimezone('Asia/Jakarta')->toDateString() !== $date
                        || FinanceEntry::query()->where('cash_movement_id', $cash->id)->exists()) {
                        throw ValidationException::withMessages(['cash_movement_id' => 'Kas keluar sudah digunakan atau nominal dan tanggal berbeda.']);
                    }
                }

                if ($photo) {
                    $path = $photo->store('finance', 'local');
                    if (! $path) {
                        throw new RuntimeException('Foto nota gagal disimpan.');
                    }
                }
                $entry = new FinanceEntry;
                $entry->forceFill($key + [
                    'actor_id' => $actor->id, 'purchase_id' => $purchase?->id, 'posted_on' => $date, 'amount' => $amount,
                    'fingerprint' => $fingerprint, 'photo' => $path,
                ] + array_intersect_key($data, array_flip(['due_on', 'purchase_item_id', 'quantity', 'cash_movement_id', 'category', 'note'])))->save();
                ($this->audit)($actor, 'finance.'.$kind, $entry, [], $entry->toArray());

                return $entry;
            });
        } catch (Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $data */
    private function returnGoods(User $actor, Purchase $purchase, array $data): int
    {
        $line = $purchase->items()->findOrFail((int) $data['purchase_item_id']);
        $qty = (int) $data['quantity'];
        $returned = FinanceEntry::query()->where('purchase_item_id', $line->id)->where('kind', 'return')->sum('quantity');
        $receipt = StockMovement::query()->where('reference_type', Purchase::class)->where('reference_id', $purchase->id)
            ->where('type', StockMovementType::Receipt)->where('ingredient_id', $line->ingredient_id)->first();
        if (! $receipt || $qty > $line->quantity - $returned || $line->quantity < 1 || $receipt->unit_id !== $line->ingredient->base_unit_id) {
            throw ValidationException::withMessages(['quantity' => 'Periksa jumlah dan satuan penerimaan asli.']);
        }
        [$base,$remainder] = BigInteger::of($receipt->quantity)->multipliedBy($qty)->quotientAndRemainder($line->quantity);
        if (! $remainder->isZero()) {
            throw ValidationException::withMessages(['quantity' => 'Konversi retur harus bulat.']);
        }
        ($this->move)($actor, $purchase->branch_id, $line->ingredient_id, -$base->toInt(), StockMovementType::SupplierReturn,
            'Retur '.$data['reference'].' · '.$data['note'], StockMovement::class, $receipt->id);

        return $qty * $line->unit_price;
    }
}
