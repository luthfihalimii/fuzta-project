<?php

namespace App\Modules\Purchasing\Actions;

use App\Models\User;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Purchasing\Data\RecordPurchaseData;
use App\Modules\Purchasing\Enums\PurchaseOrderStatus;
use App\Modules\Purchasing\Models\Purchase;
use App\Modules\Purchasing\Models\PurchaseItem;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManagePurchaseOrders
{
    public function __construct(
        private readonly RecordPurchase $recordPurchase,
        private readonly WriteAuditLog $audit,
    ) {}

    public function create(User $owner, RecordPurchaseData $data): PurchaseOrder
    {
        $this->requireOwner($owner);

        return DB::transaction(function () use ($owner, $data): PurchaseOrder {
            $query = PurchaseOrder::query()->where('branch_id', $data->branchId)->where('idempotency_key', $data->idempotencyKey);
            $existing = (clone $query)->first();

            if ($existing !== null) {
                return $this->replayDraft($existing, $data);
            }

            ['lines' => $lines, 'total' => $total] = $this->recordPurchase->prepare($owner, $data);
            $now = now();
            $created = PurchaseOrder::query()->insertOrIgnore([
                'branch_id' => $data->branchId,
                'supplier_id' => $data->supplierId,
                'created_by' => $owner->id,
                'idempotency_key' => $data->idempotencyKey,
                'status' => PurchaseOrderStatus::Draft->value,
                'total' => $total,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $order = $query->firstOrFail();

            if ($created === 0) {
                return $this->replayDraft($order, $data);
            }
            $order->items()->createMany(array_map(fn (array $line) => [
                'ingredient_id' => $line['ingredient']->id,
                'unit_id' => $line['unit_id'],
                'base_unit_id' => $line['base_unit_id'],
                'quantity' => $line['quantity'],
                'base_quantity' => $line['base_quantity'],
                'unit_price' => $line['unit_price'],
            ], $lines));

            ($this->audit)($owner, 'purchase_order.created', $order, [], [
                'status' => $order->status->value,
                'supplier_id' => $order->supplier_id,
                'total' => $order->total,
            ]);

            return $order;
        });
    }

    public function approve(User $owner, PurchaseOrder $order): void
    {
        $this->requireOwner($owner);

        DB::transaction(function () use ($owner, $order): void {
            $order = $this->locked($order);

            if ($order->approved_at !== null) {
                return;
            }

            if ($order->status !== PurchaseOrderStatus::Draft) {
                throw ValidationException::withMessages(['status' => 'Hanya draf yang dapat disetujui.']);
            }

            $order->update(['approved_at' => now()]);
            $this->transition($owner, $order, PurchaseOrderStatus::Approved, 'approved', ['total' => $order->total]);
        });
    }

    /**
     * @param  list<array{purchase_order_item_id: int, quantity: int, batch_code?: ?string, expires_on?: ?string}>  $items
     */
    public function receive(User $owner, PurchaseOrder $order, string $key, string $date, ?string $reference, array $items): Purchase
    {
        $this->requireOwner($owner);

        return DB::transaction(function () use ($owner, $order, $key, $date, $reference, $items): Purchase {
            $order = $this->locked($order);
            $receiptKey = "po:{$order->id}:".strtolower($key);
            $existing = $order->receipts()->where('idempotency_key', $receiptKey)->first();

            if ($existing !== null) {
                return $this->replayReceipt($order, $existing, $date, $reference, $items);
            }

            if (! $order->status->canReceive() || $order->approved_at === null) {
                throw ValidationException::withMessages(['status' => 'PO harus disetujui dan masih memiliki sisa barang.']);
            }

            if ($date < $order->approved_at->setTimezone('Asia/Jakarta')->toDateString()) {
                throw ValidationException::withMessages(['received_at' => 'Tanggal penerimaan tidak boleh sebelum persetujuan PO.']);
            }

            if (Purchase::query()->where('branch_id', $order->branch_id)->where('idempotency_key', $receiptKey)->exists()) {
                throw ValidationException::withMessages(['idempotency_key' => 'Kunci penerimaan sudah digunakan.']);
            }

            $lines = $order->items->keyBy('id');
            $receiptItems = [];
            $expectedUnits = [];

            foreach ($items as $index => $input) {
                $line = $lines->get($input['purchase_order_item_id']);
                $quantity = $input['quantity'];

                if ($line === null || $quantity > $line->quantity - $line->received_quantity) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'Jumlah harus sesuai dengan sisa pada baris PO ini.',
                    ]);
                }

                $receiptItems[] = [
                    'ingredient_id' => $line->ingredient_id,
                    'unit_id' => $line->unit_id,
                    'quantity' => $quantity,
                    'unit_price' => $line->unit_price,
                    'batch_code' => $input['batch_code'] ?? null,
                    'expires_on' => $input['expires_on'] ?? null,
                ];
                $expectedUnits[$line->ingredient_id] = [
                    $line->base_unit_id,
                    $this->proportionalBase($line, $quantity, $index),
                ];
            }

            $receipt = ($this->recordPurchase)($owner, new RecordPurchaseData(
                branchId: $order->branch_id,
                supplierId: $order->supplier_id,
                receivedAt: $date,
                reference: $reference,
                idempotencyKey: $receiptKey,
                items: $receiptItems,
            ), $expectedUnits);

            $order->receipts()->attach($receipt->id);

            foreach ($items as $input) {
                $lines[$input['purchase_order_item_id']]->increment('received_quantity', $input['quantity']);
            }

            $hasRemaining = $lines->contains(fn (PurchaseOrderItem $line) => $line->received_quantity < $line->quantity);
            $this->transition($owner, $order, $hasRemaining ? PurchaseOrderStatus::PartiallyReceived : PurchaseOrderStatus::Received, 'received', [
                'purchase_id' => $receipt->id,
                'items' => $items,
            ]);

            return $receipt;
        });
    }

    public function cancel(User $owner, PurchaseOrder $order, string $reason): void
    {
        $this->requireOwner($owner);

        DB::transaction(function () use ($owner, $order, $reason): void {
            $order = $this->locked($order);

            if ($order->status === PurchaseOrderStatus::Cancelled) {
                return;
            }

            if ($order->status === PurchaseOrderStatus::Received) {
                throw ValidationException::withMessages(['status' => 'Semua barang sudah diterima.']);
            }

            $order->update(['cancel_reason' => $reason]);
            $this->transition($owner, $order, PurchaseOrderStatus::Cancelled, 'cancelled', [], $reason);
        });
    }

    private function replayDraft(PurchaseOrder $order, RecordPurchaseData $data): PurchaseOrder
    {
        $original = $order->items->mapWithKeys(fn (PurchaseOrderItem $line) => [
            $line->ingredient_id => [$line->unit_id, $line->quantity, $line->unit_price],
        ])->sortKeys()->all();
        $requested = collect($data->items)->mapWithKeys(fn (array $line) => [
            $line['ingredient_id'] => [$line['unit_id'], $line['quantity'], $line['unit_price']],
        ])->sortKeys()->all();

        if ($order->supplier_id !== $data->supplierId || $original !== $requested) {
            $this->rejectChangedRequest();
        }

        return $order;
    }

    /** @param list<array{purchase_order_item_id: int, quantity: int, batch_code?: ?string, expires_on?: ?string}> $items */
    private function replayReceipt(PurchaseOrder $order, Purchase $receipt, string $date, ?string $reference, array $items): Purchase
    {
        $orderLineIds = $order->items->pluck('id', 'ingredient_id');
        $lots = StockMovement::query()->where('reference_type', Purchase::class)
            ->where('reference_id', $receipt->id)->where('type', 'receipt')->get()->keyBy('ingredient_id');
        $original = $receipt->items->mapWithKeys(fn (PurchaseItem $line) => [
            ($orderLineIds->get($line->ingredient_id) ?? 0) => [$line->quantity, $lots->get($line->ingredient_id)?->batch_code, $lots->get($line->ingredient_id)?->expires_on],
        ])->sortKeys()->all();
        $requested = collect($items)->mapWithKeys(fn (array $input) => [$input['purchase_order_item_id'] => [$input['quantity'], $input['batch_code'] ?? null, $input['expires_on'] ?? null]])->sortKeys()->all();

        if ($receipt->received_at->toDateString() !== $date || $receipt->reference !== $reference || $original !== $requested) {
            $this->rejectChangedRequest();
        }

        return $receipt;
    }

    private function rejectChangedRequest(): never
    {
        throw ValidationException::withMessages([
            'idempotency_key' => 'Kunci ini sudah dipakai untuk data berbeda. Periksa PO dan penerimaan yang tercatat.',
        ]);
    }

    private function proportionalBase(PurchaseOrderItem $line, int $quantity, int $index): int
    {
        $divisor = $line->quantity;
        $remainder = $line->base_quantity;
        // Reduce the approved ratio before multiplication to keep the result within integer range.
        while ($remainder !== 0) {
            [$divisor, $remainder] = [$remainder, $divisor % $remainder];
        }

        $denominator = intdiv($line->quantity, $divisor);

        if ($quantity % $denominator !== 0) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => 'Jumlah ini tidak menghasilkan satuan dasar bulat sesuai PO.',
            ]);
        }

        return intdiv($quantity, $denominator) * intdiv($line->base_quantity, $divisor);
    }

    private function locked(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    private function requireOwner(User $actor): void
    {
        if (! $actor->isOwner()) {
            throw new AuthorizationException;
        }
    }

    /** @param array<string, mixed> $details */
    private function transition(User $owner, PurchaseOrder $order, PurchaseOrderStatus $status, string $action, array $details = [], ?string $reason = null): void
    {
        $previous = $order->status;
        $order->update(['status' => $status]);
        ($this->audit)($owner, "purchase_order.{$action}", $order, ['status' => $previous->value], ['status' => $status->value, ...$details], $reason);
    }
}
