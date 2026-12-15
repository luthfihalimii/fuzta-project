<?php

namespace App\Modules\Purchasing\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Purchasing\Models\Purchase;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class SupplierPriceHistory
{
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
