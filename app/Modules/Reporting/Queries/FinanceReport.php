<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Reporting\Models\FinanceEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class FinanceReport
{
    public function __construct(private DailySalesQuery $sales, private IngredientMarginQuery $margins) {}

    /** @return array{profit:?int,due:int} */
    public function today(int $branch, CarbonImmutable $day): array
    {
        $date = $day->toDateString();
        $margin = ($this->margins)($day->startOfDay(), $day->endOfDay(), $branch);
        $expenses = (int) FinanceEntry::query()->where('branch_id', $branch)->where('kind', 'expense')->where('posted_on', $date)->sum('amount');

        return [
            'profit' => $this->profit($margin, $expenses),
            'due' => DB::query()->fromSub($this->balances($branch), 'b')->where('balance', '>', 0)->where('due_on', '<=', $date)->count(),
        ];
    }

    /** @param array{incomplete_orders:int, gross_margin:?int} $margin */
    private function profit(array $margin, int $expenses): ?int
    {
        return $margin['incomplete_orders'] ? null : ($margin['gross_margin'] ?? 0) - $expenses;
    }

    private function balances(int $branch): Builder
    {
        return DB::table('finance_entries')->where('branch_id', $branch)->whereNotNull('purchase_id')->where('kind', '!=', 'photo')
            ->groupBy('purchase_id')->selectRaw("purchase_id, MAX(due_on) as due_on, SUM(CASE WHEN kind IN ('invoice','credit') THEN amount ELSE -amount END)::bigint AS balance");
    }

    /** @return array<string,mixed> */
    public function __invoke(int $branch, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return DB::transaction(function () use ($branch, $from, $to) {
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }
            $days = (int) $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
            $current = $this->period($branch, $from, $to, true);
            $previous = $this->period($branch, $from->subDays($days), $from->subDay()->endOfDay(), false);
            $debt = $this->balances($branch);
            $bills = DB::table('purchases as p')->join('suppliers as s', 's.id', '=', 'p.supplier_id')
                ->leftJoinSub($debt, 'd', 'p.id', '=', 'd.purchase_id')->where('p.branch_id', $branch)
                ->where(fn ($q) => $q->whereNull('d.balance')->orWhere('d.balance', '!=', 0))
                ->select('p.id', 'p.total', 'p.reference', 's.name', 'd.due_on', 'd.balance')
                ->orderBy('d.due_on')->orderByDesc('p.id')->get();

            return [
                'current' => $current, 'previous' => $previous,
                'bills' => $bills,
                'entries' => FinanceEntry::query()->where('branch_id', $branch)->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])
                    ->select(['id', 'kind', 'purchase_id', 'amount', 'reference', 'posted_on', 'category', 'note', 'cash_movement_id'])
                    ->selectRaw('photo IS NOT NULL as has_photo')->orderByDesc('posted_on')->orderByDesc('id')->get(),
            ];
        });
    }

    /** @return array<string,mixed> */
    private function period(int $branch, CarbonImmutable $from, CarbonImmutable $to, bool $menus): array
    {
        $sales = ($this->sales)($from, $to, $branch);
        $margin = ($this->margins)($from, $to, $branch, $menus);
        $entries = FinanceEntry::query()->where('branch_id', $branch)->whereBetween('posted_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('kind,category,SUM(amount) AS total')->groupBy('kind', 'category')->get();
        $expense = (int) $entries->where('kind', 'expense')->sum('total');
        $paid = (int) $entries->where('kind', 'payment')->sum('total');
        $credit = (int) $entries->where('kind', 'credit')->sum('total');
        $cash = $sales['payments_received'] - $sales['voided_payments'] - $sales['refunds_recorded'] - $paid + $credit - $expense;

        return [
            'from' => $from->toDateString(), 'to' => $to->toDateString(),
            'gross' => $sales['gross_sales'], 'orders' => $sales['order_count'], 'average' => $sales['average_order_value'],
            'net' => $margin['net_revenue'], 'cost' => $margin['known_ingredient_cost'], 'incomplete' => $margin['incomplete_orders'],
            'expenses' => $expense, 'profit' => $this->profit($margin, $expense),
            'received' => $sales['payments_received'], 'refunds' => $sales['refunds_recorded'], 'voids' => $sales['voided_payments'],
            'supplier_paid' => $paid, 'credits' => $credit, 'cash' => $cash,
            'categories' => $entries->where('kind', 'expense')->map(fn ($row) => ['name' => $row->category, 'amount' => (int) $row->getAttribute('total')])->values(),
            'menus' => $margin['menus'] ?? [],
        ];
    }
}
