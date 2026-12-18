<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Ordering\Enums\OrderChannel;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DailySalesQuery
{
    /**
     * @return array{
     *     order_count: int,
     *     gross_sales: int,
     *     average_order_value: int,
     *     product_sales: int,
     *     delivery_fees: int,
     *     payments_received: int,
     *     refunds_recorded: int,
     *     voided_payments: int,
     *     by_payment_method: list<array{method: string, label: string, order_count: int, amount: int}>,
     *     by_channel: list<array{channel: string, label: string, order_count: int, amount: int}>
     * }
     */
    public function __invoke(
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?int $branchId = null,
    ): array {
        $fromUtc = $from->utc();
        $toUtc = $to->utc();

        $summary = $this->paidOrders($fromUtc, $toUtc, $branchId)
            ->selectRaw('COUNT(*) as order_count, COALESCE(SUM(total), 0) as gross_sales, COALESCE(SUM(subtotal), 0) as product_sales, COALESCE(SUM(delivery_fee), 0) as delivery_fees')
            ->first();

        $orderCount = (int) $summary->order_count;
        $grossSales = (int) $summary->gross_sales;

        $byPaymentMethod = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', PaymentStatus::Paid->value)
            ->where('orders.payment_status', PaymentStatus::Paid->value)
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('orders.created_at', [$fromUtc, $toUtc])
            ->when($branchId !== null, fn ($query) => $query->where('orders.branch_id', $branchId))
            ->groupBy('payments.method')
            ->orderBy('payments.method')
            ->selectRaw('payments.method, COUNT(*) as order_count, COALESCE(SUM(payments.amount), 0) as amount')
            ->get()
            ->map(fn (object $row) => [
                'method' => (string) $row->method,
                'label' => PaymentMethod::tryFrom($row->method)?->label() ?? (string) $row->method,
                'order_count' => (int) $row->order_count,
                'amount' => (int) $row->amount,
            ])
            ->values()
            ->all();

        $byChannel = $this->paidOrders($fromUtc, $toUtc, $branchId)
            ->groupBy('channel')
            ->orderBy('channel')
            ->selectRaw('channel, COUNT(*) as order_count, COALESCE(SUM(total), 0) as amount')
            ->get()
            ->map(fn (object $row) => [
                'channel' => (string) $row->channel,
                'label' => OrderChannel::tryFrom($row->channel)?->label() ?? (string) $row->channel,
                'order_count' => (int) $row->order_count,
                'amount' => (int) $row->amount,
            ])
            ->values()
            ->all();

        $payments = DB::table('payments')->join('orders', 'orders.id', '=', 'payments.order_id')
            ->when($branchId !== null, fn ($query) => $query->where('orders.branch_id', $branchId));
        $received = (int) (clone $payments)->whereBetween('payments.paid_at', [$fromUtc, $toUtc])->sum('payments.amount');
        $late = (int) (clone $payments)->join('payment_events', 'payment_events.payment_id', '=', 'payments.id')
            ->where('payment_events.type', PaymentEventType::LatePaid->value)
            ->whereBetween('payment_events.created_at', [$fromUtc, $toUtc])->sum('payment_events.amount');
        $refunds = (int) (clone $payments)->join('refunds', 'refunds.payment_id', '=', 'payments.id')
            ->whereBetween('refunds.refunded_at', [$fromUtc, $toUtc])->sum('refunds.amount');
        $voided = (int) $payments->whereNotNull('payments.paid_at')
            ->whereBetween('payments.voided_at', [$fromUtc, $toUtc])->sum('payments.amount');

        return [
            'order_count' => $orderCount,
            'gross_sales' => $grossSales,
            'average_order_value' => $orderCount > 0 ? intdiv($grossSales, $orderCount) : 0,
            'product_sales' => (int) $summary->product_sales,
            'delivery_fees' => (int) $summary->delivery_fees,
            'payments_received' => $received + $late,
            'refunds_recorded' => $refunds,
            'voided_payments' => $voided,
            'by_payment_method' => array_values($byPaymentMethod),
            'by_channel' => array_values($byChannel),
        ];
    }

    private function paidOrders(CarbonImmutable $fromUtc, CarbonImmutable $toUtc, ?int $branchId): Builder
    {
        return DB::table('orders')
            ->where('payment_status', PaymentStatus::Paid->value)
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('created_at', [$fromUtc, $toUtc])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId));
    }

    /** @return list<array{date: string, gross_sales: int, order_count: int}> */
    public function trend(CarbonImmutable $today, ?int $branchId): array
    {
        $start = $today->subDays(29)->startOfDay();
        $daily = $this->paidOrders($start->utc(), $today->endOfDay()->utc(), $branchId)
            ->selectRaw("DATE(created_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Jakarta') AS day, SUM(total) AS gross_sales, COUNT(*) AS order_count")
            ->groupBy('day')
            ->get()->keyBy('day');

        $trend = [];
        for ($day = $start; $day <= $today; $day = $day->addDay()) {
            $date = $day->toDateString();
            $trend[] = [
                'date' => $date,
                'gross_sales' => (int) ($daily[$date]->gross_sales ?? 0),
                'order_count' => (int) ($daily[$date]->order_count ?? 0),
            ];
        }

        return $trend;
    }
}
