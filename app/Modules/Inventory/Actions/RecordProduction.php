<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Enums\StockMovementType as Type;
use App\Modules\Inventory\Models\ProductionRun;
use App\Modules\Purchasing\Queries\SupplierPriceHistory;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordProduction
{
    public function __construct(private RecordStockMovement $move, private SupplierPriceHistory $prices, private WriteAuditLog $audit) {}

    /** @param array<string,mixed> $data */
    public function __invoke(User $actor, array $data): ProductionRun
    {
        $branch = (int) $data['branch_id'];
        abort_unless($actor->is_active && $actor->isOwner() && $actor->hasBranchAccess($branch), 403);
        $output = (int) $data['ingredient_id'];
        $inputs = collect((array) $data['inputs'])->mapWithKeys(fn ($row) => [(int) $row['ingredient_id'] => (int) $row['quantity']])->sortKeys();
        if ($inputs->has($output) || $inputs->count() !== count($data['inputs'])) {
            throw ValidationException::withMessages(['inputs' => 'Bahan baku harus unik dan berbeda dari hasil produksi.']);
        }

        return DB::transaction(function () use ($actor, $data, $branch, $output, $inputs) {
            Branch::query()->where('is_active', true)->lockForUpdate()->findOrFail($branch);
            $keys = ['branch_id' => $branch, 'ingredient_id' => $output, 'batch_code' => $data['batch_code']];
            $values = ['actor_id' => $actor->id, 'output_quantity' => (int) $data['output_quantity'], 'waste' => (int) $data['waste']];
            $fingerprint = hash('sha256', json_encode([$inputs, $values, $data['expires_on']], JSON_THROW_ON_ERROR));
            $existing = ProductionRun::query()->where($keys)->first();
            if ($existing) {
                if ($existing->fingerprint !== $fingerprint) {
                    throw ValidationException::withMessages(['batch_code' => 'Batch sudah dicatat dengan rincian berbeda.']);
                }

                return $existing;
            }
            $run = new ProductionRun;
            $run->forceFill($keys + $values + ['fingerprint' => $fingerprint])->save();
            $cost = BigRational::zero();
            $reason = 'Produksi batch '.$data['batch_code'];
            foreach ($inputs as $ingredient => $quantity) {
                $movement = ($this->move)($actor, $branch, $ingredient, -$quantity, Type::ProductionInput, $reason, ProductionRun::class, $run->id);
                $price = $this->prices->costs()->where('branch_id', $branch)->where('ingredient_id', $ingredient)
                    ->where('base_unit_id', $movement->unit_id)->where('receipt_movement_id', '<', $movement->id)
                    ->where('received_at', '<=', now('Asia/Jakarta')->toDateString())
                    ->orderByDesc('received_at')->orderByDesc('receipt_movement_id')->first();
                $cost = $price?->line_total === null ? null : $cost?->plus(BigRational::ofFraction($price->line_total, $price->base_quantity)->multipliedBy($quantity));
            }
            $run->cost = $cost?->toScale(0, RoundingMode::HalfUp)->toInt();
            $run->save();
            ($this->move)($actor, $branch, $output, $values['output_quantity'], Type::ProductionYield, $reason, ProductionRun::class, $run->id, $data['batch_code'], $data['expires_on']);
            ($this->audit)($actor, 'production.recorded', $run, [], $keys + $values + ['inputs' => $inputs->all(), 'cost' => $run->cost, 'expires_on' => $data['expires_on']]);

            return $run;
        });
    }
}
