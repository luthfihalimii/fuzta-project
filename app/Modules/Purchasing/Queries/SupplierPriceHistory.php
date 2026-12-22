<?php

namespace App\Modules\Purchasing\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\ProductionRun;
use App\Modules\Purchasing\Models\Purchase;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SupplierPriceHistory
{
    public function costs(): Builder
    {
        $receipts = $this->rows()->whereNotNull('receipt_movement_id')->select([
            'branch_id', 'ingredient_id', 'base_unit_id', 'base_quantity', 'line_total', 'received_at', 'recorded_at', 'receipt_movement_id',
        ]);
        $outputs = DB::table('production_runs as r')->join('stock_movements as m', 'm.reference_id', '=', 'r.id')
            ->where('m.reference_type', ProductionRun::class)
            ->where('m.type', StockMovementType::ProductionYield->value)
            ->selectRaw("m.branch_id,m.ingredient_id,m.unit_id,m.quantity,r.cost,((m.created_at AT TIME ZONE 'UTC') AT TIME ZONE 'Asia/Jakarta')::date,m.created_at,m.id");

        return DB::query()->fromSub($receipts->unionAll($outputs), 'supplier_prices');
    }

    public function rows(): Builder
    {
        // The receipt ledger preserves the conversion applied on the day of receipt.
        $receipt = DB::table('stock_movements')
            ->where('reference_type', Purchase::class)
            ->where('type', StockMovementType::Receipt->value)
            ->whereColumn('reference_id', 'p.id')
            ->whereColumn('branch_id', 'p.branch_id')
            ->whereColumn('ingredient_id', 'pi.ingredient_id')
            ->selectRaw('MIN(id) AS movement_id, MIN(unit_id) AS unit_id, MIN(quantity) AS quantity')
            ->havingRaw('COUNT(*) = 1 AND MIN(quantity) > 0');

        $prices = DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->leftJoinLateral($receipt, 'receipt')
            ->select([
                'pi.id as purchase_item_id', 'p.id as purchase_id', 'p.branch_id',
                'p.supplier_id', 'pi.ingredient_id', 'p.received_at',
                'p.created_at as recorded_at', 'p.reference', 'pi.unit_id',
                'pi.quantity', 'pi.unit_price', 'pi.line_total',
                'receipt.movement_id as receipt_movement_id',
                'receipt.quantity as base_quantity', 'receipt.unit_id as base_unit_id',
            ]);

        return DB::query()->fromSub($prices, 'supplier_prices');
    }
}
