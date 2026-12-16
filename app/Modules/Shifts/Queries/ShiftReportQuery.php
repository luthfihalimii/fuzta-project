<?php

namespace App\Modules\Shifts\Queries;

use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Refund;
use App\Modules\Shifts\Actions\CalculateShiftTotals;
use App\Modules\Shifts\Enums\ShiftCloseType;
use App\Modules\Shifts\Models\CashierShift;
use App\Modules\Shifts\Support\ShiftPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

class ShiftReportQuery
{
    public function __construct(
        private readonly CalculateShiftTotals $calculateTotals,
    ) {}

    /**
     * @param  array{from?: string, to?: string, branch?: int|null, user?: int|null, status?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function list(array $filters): LengthAwarePaginator
    {
        return $this->query($filters)
            ->with(['branch', 'user'])
            ->latest('opened_at')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (CashierShift $shift) => $this->row($shift));
    }

    /**
     * @param  array{from?: string, to?: string, branch?: int|null, user?: int|null}  $filters
     * @return list<array<string, mixed>>
     */
    public function performance(array $filters): array
    {
        $refunds = Refund::query()
            ->join('payments', 'payments.id', '=', 'refunds.payment_id')
            ->whereColumn('payments.shift_id', 'cashier_shifts.id')
            ->whereColumn('refunds.refunded_at', '>', 'cashier_shifts.closed_at')
            ->selectRaw('COALESCE(SUM(refunds.amount), 0)');

        $shifts = $this->query($filters)
            ->select('branch_id', 'user_id', 'closed_at', 'close_type', 'reconciled_at', 'variance')
            ->withCount(['payments as paid_transaction_count' => fn (Builder $query) => $query
                ->where('status', PaymentStatus::Paid->value)])
            ->selectSub($refunds, 'post_close_refund_total');

        $rows = CashierShift::query()
            ->fromSub($shifts, 'cashier_shifts')
            ->with(['branch:id,name', 'user:id,name'])
            ->select('branch_id', 'user_id')
            ->selectRaw(<<<'SQL'
                COUNT(*) AS shift_count,
                SUM(paid_transaction_count) AS paid_transaction_count,
                COUNT(*) FILTER (WHERE closed_at IS NOT NULL AND variance <> 0) AS variance_shift_count,
                SUM(variance) FILTER (WHERE closed_at IS NOT NULL AND variance > 0) AS cash_over_total,
                SUM(-variance) FILTER (WHERE closed_at IS NOT NULL AND variance < 0) AS cash_short_total,
                COUNT(*) FILTER (WHERE closed_at IS NOT NULL AND close_type = ? AND reconciled_at IS NULL) AS unreconciled_count,
                SUM(post_close_refund_total) AS post_close_refund_total
                SQL, [ShiftCloseType::Auto->value])
            ->groupBy('branch_id', 'user_id')
            ->orderBy('branch_id')
            ->orderBy('user_id')
            ->get()
            ->map(fn (CashierShift $row) => [
                'branch_id' => $row->branch_id,
                'branch_name' => $row->branch?->name,
                'user_id' => $row->user_id,
                'cashier_name' => $row->user?->name,
                'shift_count' => (int) $row->getAttribute('shift_count'),
                'paid_transaction_count' => (int) $row->getAttribute('paid_transaction_count'),
                'variance_shift_count' => (int) $row->getAttribute('variance_shift_count'),
                'cash_over_total' => (int) $row->getAttribute('cash_over_total'),
                'cash_short_total' => (int) $row->getAttribute('cash_short_total'),
                'unreconciled_count' => (int) $row->getAttribute('unreconciled_count'),
                'post_close_refund_total' => (int) $row->getAttribute('post_close_refund_total'),
            ])
            ->all();

        return array_values($rows);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(CashierShift $shift): array
    {
        $shift->load(['branch', 'user', 'cashMovements.actor', 'orders']);

        $totals = $shift->closed_at !== null && $shift->cash_sales_total !== null
            ? [
                'cash_sales_total' => $shift->cash_sales_total,
                'qris_sales_total' => $shift->qris_sales_total ?? 0,
                'cash_in_total' => $shift->cash_in_total ?? 0,
                'cash_out_total' => $shift->cash_out_total ?? 0,
                'expected_cash' => $shift->expected_cash ?? 0,
            ]
            : ($this->calculateTotals)($shift);

        return [
            'shift' => ShiftPresenter::summary($shift),
            'summary' => [
                ...$totals,
                'order_count' => $shift->orders->count(),
                'movement_count' => $shift->cashMovements->count(),
            ],
            'totals' => $totals,
            'movements' => $shift->cashMovements
                ->map(fn ($movement) => [
                    'id' => $movement->id,
                    'direction' => $movement->direction->value,
                    'amount' => $movement->amount,
                    'reason' => $movement->reason,
                    'actor_name' => $movement->actor?->name,
                    'created_at' => $movement->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'orders' => $shift->orders
                ->map(fn ($order) => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'total' => $order->total,
                    'status' => $order->status->value,
                    'payment_status' => $order->payment_status->value,
                    'created_at' => $order->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array{from?: string, to?: string, branch?: int|null, user?: int|null, status?: string|null}  $filters
     * @return Builder<CashierShift>
     */
    private function query(array $filters): Builder
    {
        $from = isset($filters['from']) && $filters['from'] !== ''
            ? CarbonImmutable::parse($filters['from'], (string) config('shifts.timezone', 'Asia/Jakarta'))->startOfDay()
            : null;
        $to = isset($filters['to']) && $filters['to'] !== ''
            ? CarbonImmutable::parse($filters['to'], (string) config('shifts.timezone', 'Asia/Jakarta'))->endOfDay()
            : null;

        $branch = $filters['branch'] ?? null;
        $user = $filters['user'] ?? null;

        return CashierShift::query()
            ->when($from !== null, fn (Builder $query) => $query->where('opened_at', '>=', $from->utc()))
            ->when($to !== null, fn (Builder $query) => $query->where('opened_at', '<=', $to->utc()))
            ->when($branch !== null, fn (Builder $query) => $query->where('branch_id', $branch))
            ->when($user !== null, fn (Builder $query) => $query->where('user_id', $user))
            ->when(($filters['status'] ?? null) === 'open', fn (Builder $query) => $query->whereNull('closed_at'))
            ->when(($filters['status'] ?? null) === 'unreconciled', fn (Builder $query) => $query
                ->where('close_type', 'auto')
                ->whereNull('reconciled_at'))
            ->when(($filters['status'] ?? null) === 'closed', fn (Builder $query) => $query->whereNotNull('closed_at'));
    }

    /**
     * @return array<string, mixed>
     */
    private function row(CashierShift $shift): array
    {
        return [
            ...ShiftPresenter::summary($shift),
            'branch_code' => $shift->branch?->code,
            'branch_name' => $shift->branch?->name,
            'cashier_name' => $shift->user?->name,
        ];
    }
}
