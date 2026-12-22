<?php

namespace App\Modules\Reporting\Queries;

use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Purchasing\Queries\SupplierPriceHistory;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use stdClass;

class IngredientMarginQuery
{
    public function __construct(private readonly SupplierPriceHistory $history) {}

    /**
     * @return array{order_count: int, net_revenue: int, known_ingredient_cost: int, gross_margin: ?int, incomplete_orders: int, menus?: list<array<string,mixed>>}
     */
    public function __invoke(CarbonImmutable $from, CarbonImmutable $to, ?int $branchId, bool $withMenus = false): array
    {
        $revenue = BigRational::zero();
        $cost = BigRational::zero();
        $menus = [];
        $orderCount = 0;
        $incompleteOrders = 0;

        Order::query()
            ->whereBetween('created_at', [$from->utc(), $to->utc()])
            ->when($branchId !== null, fn ($query) => $query->where('branch_id', $branchId))
            ->whereIn('payment_status', [PaymentStatus::Paid, PaymentStatus::Voided])
            ->when($withMenus, fn ($q) => $q->with('items'))
            ->with(['payment.refunds', 'payment.events' => fn ($events) => $events->where('type', PaymentEventType::LatePaid)])
            ->withExists(['statusEvents as was_prepared' => fn ($events) => $events->where(
                fn ($status) => $status
                    ->whereIn('to_status', [OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed])
                    ->orWhereIn('from_status', [OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Completed]),
            )])
            ->chunkById(200, function (Collection $orders) use (&$revenue, &$cost, &$orderCount, &$incompleteOrders, &$menus, $withMenus): void {
                [$consumptions, $returns] = $this->movements($orders->modelKeys());

                foreach ($orders as $order) {
                    $orderCount++;
                    $net = $this->merchandiseRevenue($order);
                    $revenue = $revenue->plus($net);
                    $rates = [];
                    $usage = $consumptions->get($order->id, collect());
                    $restored = $returns->get($order->id, collect())->mapWithKeys(
                        fn ($movement) => [$this->ingredientKey($movement) => (int) $movement->quantity],
                    );

                    $expectsUsage = $order->status !== OrderStatus::Cancelled
                        || $order->getAttribute('was_prepared')
                        || $usage->isNotEmpty();
                    $incomplete = $expectsUsage
                        && ($usage->isEmpty() || $order->getAttribute('complete_recipe_coverage') !== true);

                    foreach ($usage as $movement) {
                        $key = $this->ingredientKey($movement);
                        $used = -(int) $movement->quantity;
                        $returned = min($used, $restored->get($key, 0));
                        $restored->put($key, $restored->get($key, 0) - $returned);
                        $retained = $used - $returned;

                        $rates[$movement->ingredient_id] = BigRational::zero();
                        if ($retained === 0) {
                            continue;
                        }

                        if ($movement->base_quantity === null || $movement->line_total === null) {
                            $incomplete = true;

                            continue;
                        }

                        $unitRate = BigRational::ofFraction((string) $movement->line_total, (string) $movement->base_quantity);
                        $cost = $cost->plus($unitRate->multipliedBy($retained));
                        $rates[$movement->ingredient_id] = $unitRate->multipliedBy($retained)->dividedBy($used);
                    }

                    $incomplete = $incomplete || $restored->contains(fn (int $quantity) => $quantity > 0);
                    if ($incomplete) {
                        $incompleteOrders++;
                    }
                    if ($withMenus && $expectsUsage) {
                        $total = $order->items->sum('line_total');
                        foreach ($order->items as $item) {
                            $key = $item->product_id.':'.$item->product_name;
                            $menus[$key] ??= ['name' => $item->product_name, 'revenue' => BigRational::zero(), 'cost' => BigRational::zero(), 'missing' => false];
                            if ($total > 0) {
                                $menus[$key]['revenue'] = $menus[$key]['revenue']->plus($net->multipliedBy($item->line_total)->dividedBy($total));
                            }
                            $recipe = $item->recipe_quantities;
                            if ($incomplete || ! $recipe || array_diff_key($recipe, $rates)) {
                                $menus[$key]['missing'] = true;

                                continue;
                            }
                            foreach ($recipe as $id => $qty) {
                                $menus[$key]['cost'] = $menus[$key]['cost']->plus($rates[$id]->multipliedBy($qty));
                            }
                        }
                    }
                }
            });

        $netRevenue = $revenue->toScale(0, RoundingMode::HalfUp)->toInt();
        $knownCost = $cost->toScale(0, RoundingMode::HalfUp)->toInt();

        return [
            'order_count' => $orderCount,
            'net_revenue' => $netRevenue,
            'known_ingredient_cost' => $knownCost,
            'gross_margin' => $orderCount > 0 && $incompleteOrders === 0
                ? $revenue->minus($cost)->toScale(0, RoundingMode::HalfUp)->toInt()
                : null,
            'incomplete_orders' => $incompleteOrders,
            ...($withMenus ? ['menus' => array_map(fn (array $row) => [
                'name' => $row['name'],
                'revenue' => $row['revenue']->toScale(0, RoundingMode::HalfUp)->toInt(),
                'cost' => $row['missing'] ? null : $row['cost']->toScale(0, RoundingMode::HalfUp)->toInt(),
                'margin' => $row['missing'] ? null : $row['revenue']->minus($row['cost'])->toScale(0, RoundingMode::HalfUp)->toInt(),
            ], array_values($menus))] : []),
        ];
    }

    private function merchandiseRevenue(Order $order): BigRational
    {
        if ($order->payment_status !== PaymentStatus::Paid) {
            return BigRational::zero();
        }

        $payment = $order->payment;
        $paid = $payment->amount ?? $order->total;
        $merchandise = max(0, min($paid, $order->subtotal, $order->total - $order->delivery_fee));

        if ($merchandise === 0) {
            return BigRational::zero();
        }

        $extraRepaid = $payment === null ? 0 : (int) $payment->events->sum('amount') - $payment->unreconciledLateAmount();
        $refunded = max(0, (int) ($payment?->refunds->sum('amount') ?? 0) - $extraRepaid);

        // Refund evidence has no line allocation. Apply its merchandise share after extra payments are reconciled.
        return BigRational::ofFraction(max(0, $paid - $refunded), $paid)->multipliedBy($merchandise);
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return array{SupportCollection<int|string, SupportCollection<int, stdClass>>, SupportCollection<int|string, SupportCollection<int, stdClass>>}
     */
    private function movements(array $orderIds): array
    {
        $latest = $this->history->costs()
            ->whereColumn('supplier_prices.branch_id', 'usage.branch_id')
            ->whereColumn('supplier_prices.ingredient_id', 'usage.ingredient_id')
            ->whereColumn('supplier_prices.base_unit_id', 'usage.unit_id')
            ->whereColumn('supplier_prices.receipt_movement_id', '<', 'usage.id')
            ->whereColumn('supplier_prices.recorded_at', '<=', 'usage.created_at')
            ->whereRaw("supplier_prices.received_at <= ((usage.created_at AT TIME ZONE 'UTC') AT TIME ZONE 'Asia/Jakarta')::date")
            ->orderByDesc('supplier_prices.received_at')
            ->orderByDesc('supplier_prices.receipt_movement_id')
            ->limit(1)
            ->select(['supplier_prices.line_total', 'supplier_prices.base_quantity']);

        $movements = DB::table('stock_movements as usage')
            ->where('usage.reference_type', Order::class)
            ->whereIn('usage.reference_id', $orderIds);

        $consumptions = (clone $movements)
            ->where('usage.type', StockMovementType::Consumption->value)
            ->where('usage.quantity', '<', 0)
            ->leftJoinLateral($latest, 'price')
            ->select(['usage.reference_id', 'usage.branch_id', 'usage.ingredient_id', 'usage.unit_id', 'usage.quantity', 'price.line_total', 'price.base_quantity'])
            ->orderBy('usage.id')
            ->get()
            ->groupBy('reference_id');

        $returns = $movements
            ->where('usage.type', StockMovementType::ConsumptionReversal->value)
            ->where('usage.quantity', '>', 0)
            ->select(['usage.reference_id', 'usage.branch_id', 'usage.ingredient_id', 'usage.unit_id'])
            ->selectRaw('SUM(usage.quantity) AS quantity')
            ->groupBy('usage.reference_id', 'usage.branch_id', 'usage.ingredient_id', 'usage.unit_id')
            ->get()
            ->groupBy('reference_id');

        return [$consumptions, $returns];
    }

    private function ingredientKey(stdClass $movement): string
    {
        return "{$movement->branch_id}:{$movement->ingredient_id}:{$movement->unit_id}";
    }
}
