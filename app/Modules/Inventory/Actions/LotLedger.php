<?php

namespace App\Modules\Inventory\Actions;

use App\Modules\Inventory\Enums\StockMovementType as Type;
use App\Modules\Inventory\Models\StockMovement;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LotLedger
{
    public static function balances(int $branch, ?int $ingredient = null): Builder
    {
        return DB::table('stock_lot_entries as e')
            ->join('stock_movements as m', 'm.id', '=', 'e.movement_id')
            ->join('stock_movements as origin', 'origin.id', '=', 'e.origin_id')
            ->where('m.branch_id', $branch)
            ->when($ingredient !== null, fn ($q) => $q->where('m.ingredient_id', $ingredient))
            ->groupBy('origin.id', 'm.ingredient_id')
            ->selectRaw('origin.id as origin_id, m.ingredient_id, origin.batch_code, origin.expires_on, SUM(e.quantity)::bigint as remaining')
            ->havingRaw('SUM(e.quantity) > 0')
            ->orderByRaw('origin.expires_on ASC NULLS LAST, origin.id');
    }

    public static function expired(int $branch, int $ingredient): int
    {
        return (int) DB::query()->fromSub(self::balances($branch, $ingredient), 'lots')
            ->where('expires_on', '<', now('Asia/Jakarta')->toDateString())->sum('remaining');
    }

    // All writers already hold the branch/ingredient balance lock until commit.
    public static function record(StockMovement $move): void
    {
        if ($move->quantity > 0 && in_array($move->type, [Type::Receipt, Type::ProductionYield], true)) {
            self::append($move->id, $move->id, $move->quantity);

            return;
        }

        $out = $move->quantity < 0;
        $return = $move->type === Type::SupplierReturn;
        if ($out) {
            $lots = self::balances($move->branch_id, $move->ingredient_id);
            if ($return) {
                $lots->where('origin.id', $move->reference_id);
            } elseif (! in_array($move->type, [Type::Waste, Type::CountCorrection], true)) {
                $lots->where(fn ($q) => $q->whereNull('origin.expires_on')->orWhere('origin.expires_on', '>=', now('Asia/Jakarta')->toDateString()));
            }
        } elseif (in_array($move->type, [Type::ConsumptionReversal, Type::TransferIn], true)) {
            $lots = DB::table('stock_lot_entries as e')->join('stock_movements as m', 'm.id', '=', 'e.movement_id')
                ->join('stock_movements as origin', 'origin.id', '=', 'e.origin_id')
                ->where('m.type', $move->type === Type::TransferIn ? Type::TransferOut->value : Type::Consumption->value)
                ->where('m.reference_id', $move->reference_id)->where('m.reference_type', $move->reference_type)
                ->where('m.ingredient_id', $move->ingredient_id)
                ->selectRaw('e.origin_id, -SUM(e.quantity)::bigint as remaining')->groupBy('origin.id', 'e.origin_id')
                ->orderByRaw('origin.expires_on ASC NULLS LAST, origin.id');
        } else {
            return;
        }

        $left = abs($move->quantity);
        foreach ($lots->get() as $lot) {
            $take = min($left, (int) $lot->remaining);
            self::append($move->id, $lot->origin_id, $out ? -$take : $take);
            $left -= $take;
            if ($left === 0) {
                return;
            }
        }
        // Old balances and opening corrections have no verifiable batch.
        if ($return) {
            throw ValidationException::withMessages(['quantity' => 'Sisa batch penerimaan ini tidak mencukupi.']);
        }
    }

    private static function append(int $movement, int $origin, int $quantity): void
    {
        DB::table('stock_lot_entries')->insert(['movement_id' => $movement, 'origin_id' => $origin, 'quantity' => $quantity]);
    }
}
