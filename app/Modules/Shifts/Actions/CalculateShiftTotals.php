<?php

namespace App\Modules\Shifts\Actions;

use App\Modules\Shifts\Enums\CashMovementDirection;
use App\Modules\Shifts\Models\CashierShift;

class CalculateShiftTotals
{
    /**
     * @return array{
     *     cash_sales_total: int,
     *     qris_sales_total: int,
     *     cash_in_total: int,
     *     cash_out_total: int,
     *     expected_cash: int
     * }
     */
    public function __invoke(CashierShift $shift): array
    {
        $sales = $shift->payments()->where('status', 'paid')
            ->selectRaw("SUM(CASE method WHEN 'cash' THEN amount WHEN 'split' THEN amount - qris_amount ELSE 0 END) AS cash,
                SUM(CASE method WHEN 'qris_static' THEN amount WHEN 'split' THEN qris_amount ELSE 0 END) AS qris")
            ->first();
        $cashSales = (int) $sales->getAttribute('cash');
        $qrisSales = (int) $sales->getAttribute('qris');

        $cashIn = (int) $shift->cashMovements()
            ->where('direction', CashMovementDirection::In->value)
            ->sum('amount');

        $cashOut = (int) $shift->cashMovements()
            ->where('direction', CashMovementDirection::Out->value)
            ->sum('amount');

        return [
            'cash_sales_total' => $cashSales,
            'qris_sales_total' => $qrisSales,
            'cash_in_total' => $cashIn,
            'cash_out_total' => $cashOut,
            'expected_cash' => (int) $shift->opening_cash + $cashSales + $cashIn - $cashOut,
        ];
    }
}
