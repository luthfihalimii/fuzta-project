<?php

namespace App\Modules\Ordering\Actions;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Support\OpeningHours;
use App\Modules\Catalog\Actions\PriceOrderItems;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Actions\ReserveOrderIngredients;
use App\Modules\Ordering\Data\CreateOrderData;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderCreated;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderItemModifier;
use App\Modules\Ordering\Support\OrderRequestFingerprint;
use App\Modules\Ordering\Support\OrderRequestLock;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shifts\Actions\ResolveOpenShift;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrder
{
    public function __construct(
        private readonly PriceOrderItems $priceOrderItems,
        private readonly GenerateOrderNumber $generateOrderNumber,
        private readonly WriteAuditLog $writeAuditLog,
        private readonly ResolveOpenShift $resolveOpenShift,
        private readonly ReserveOrderIngredients $reserveOrderIngredients,
    ) {}

    public function __invoke(User $actor, CreateOrderData $data): Order
    {
        if (! $actor->hasBranchAccess($data->branchId)) {
            throw new AuthorizationException('Anda tidak dapat membuat pesanan untuk cabang lain.');
        }

        $fingerprint = OrderRequestFingerprint::forPos($data);
        $existing = $this->findExisting($actor, $data, $fingerprint);

        if ($existing !== null) {
            return $existing;
        }

        if ($data->items === []) {
            throw ValidationException::withMessages([
                'items' => 'Pesanan harus memiliki minimal satu item.',
            ]);
        }

        try {
            return DB::transaction(function () use ($actor, $data, $fingerprint): Order {
                OrderRequestLock::acquire($data->branchId, $data->idempotencyKey);
                $branch = Branch::query()->sharedLock()->find($data->branchId);
                $existing = $this->findExisting($actor, $data, $fingerprint, lock: true);

                if ($existing !== null) {
                    return $existing;
                }

                $branch = OpeningHours::ensureOrderable($branch);

                $shift = ($this->resolveOpenShift)($actor, $data->branchId, lockForShare: true);
                $cutoff = $shift->scheduled_end_at->addMinutes((int) config('shifts.auto_close_grace_minutes', 15));

                if (now()->greaterThanOrEqualTo($cutoff)) {
                    throw ValidationException::withMessages([
                        'shift' => 'Shift sudah melewati batas pesanan. Tutup shift.',
                    ]);
                }

                $pricedItems = ($this->priceOrderItems)($data->branchId, $data->items);
                $subtotal = array_sum(array_column($pricedItems, 'line_total'));

                $order = Order::create([
                    'order_number' => ($this->generateOrderNumber)($branch),
                    'branch_id' => $data->branchId,
                    'placed_by_id' => $actor->id,
                    'shift_id' => $shift->id,
                    'channel' => $data->channel,
                    'table_number' => $data->tableNumber,
                    'customer_name' => $data->customerName,
                    'note' => $data->note,
                    'status' => OrderStatus::Queued,
                    'payment_status' => PaymentStatus::Unpaid,
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'idempotency_key' => $data->idempotencyKey,
                    'request_fingerprint' => $fingerprint,
                ]);

                foreach ($pricedItems as $line) {
                    $item = $order->items()->create(Arr::only($line, [
                        'product_id',
                        'product_name',
                        'variant_id',
                        'variant_name',
                        'quantity',
                        'unit_price',
                        'line_total',
                        'note',
                    ]));

                    foreach ($line['modifiers'] as $modifier) {
                        $item->modifiers()->create($modifier);
                    }
                }

                ($this->reserveOrderIngredients)($order);

                $order->statusEvents()->create([
                    'from_status' => null,
                    'to_status' => OrderStatus::Queued,
                    'actor_id' => $actor->id,
                ]);

                ($this->writeAuditLog)(
                    $actor,
                    'order.created',
                    $order,
                    [],
                    $this->snapshot($order),
                );

                event(new OrderCreated($order));

                return $order->load(['items.modifiers', 'statusEvents']);
            });
        } catch (QueryException $exception) {
            if ($this->isIdempotencyViolation($exception)) {
                $existing = $this->findExisting($actor, $data, $fingerprint);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    private function findExisting(User $actor, CreateOrderData $data, string $fingerprint, bool $lock = false): ?Order
    {
        $query = Order::query()
            ->where('branch_id', $data->branchId)
            ->where('idempotency_key', $data->idempotencyKey);

        if ($lock) {
            $query->lockForUpdate();
        }

        $order = $query->first();

        if ($order !== null && ($order->placed_by_id !== $actor->id
            || ($order->request_fingerprint !== null && $order->request_fingerprint !== $fingerprint))) {
            abort(409, 'Kunci idempotensi sudah dipakai.');
        }

        return $order;
    }

    private function isIdempotencyViolation(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'orders_branch_id_idempotency_key_unique');
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Order $order): array
    {
        $order->loadMissing(['items.modifiers']);

        return [
            'order_number' => $order->order_number,
            'branch_id' => $order->branch_id,
            'placed_by_id' => $order->placed_by_id,
            'shift_id' => $order->shift_id,
            'channel' => $order->channel->value,
            'table_number' => $order->table_number,
            'customer_name' => $order->customer_name,
            'note' => $order->note,
            'status' => $order->status->value,
            'payment_status' => $order->payment_status->value,
            'subtotal' => $order->subtotal,
            'total' => $order->total,
            'items' => $order->items
                ->map(fn (OrderItem $item) => [
                    'product_name' => $item->product_name,
                    'variant_name' => $item->variant_name,
                    'quantity' => $item->quantity,
                    'unit_price' => $item->unit_price,
                    'line_total' => $item->line_total,
                    'note' => $item->note,
                    'modifiers' => $item->modifiers
                        ->map(fn (OrderItemModifier $modifier) => [
                            'modifier_name' => $modifier->modifier_name,
                            'price_delta' => $modifier->price_delta,
                        ])
                        ->all(),
                ])
                ->all(),
        ];
    }
}
