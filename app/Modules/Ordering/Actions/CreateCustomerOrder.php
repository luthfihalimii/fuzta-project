<?php

namespace App\Modules\Ordering\Actions;

use App\Modules\Branches\Models\Branch;
use App\Modules\Branches\Support\OpeningHours;
use App\Modules\Catalog\Actions\PriceOrderItems;
use App\Modules\Customers\Support\PhoneNumber;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Actions\ReserveOrderIngredients;
use App\Modules\Ordering\Data\CustomerOrderData;
use App\Modules\Ordering\Enums\OrderChannel;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderCreated;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Models\OrderItem;
use App\Modules\Ordering\Models\OrderItemModifier;
use App\Modules\Ordering\Support\OrderRequestFingerprint;
use App\Modules\Ordering\Support\OrderRequestLock;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Jalur checkout customer (tanpa user/shift). Pola idempotency sama dengan
 * CreateOrder: cek sebelum + dalam transaksi + tangkap unique violation.
 */
class CreateCustomerOrder
{
    public function __construct(
        private readonly PriceOrderItems $priceOrderItems,
        private readonly GenerateOrderNumber $generateOrderNumber,
        private readonly WriteAuditLog $writeAuditLog,
        private readonly ReserveOrderIngredients $reserveOrderIngredients,
    ) {}

    public function __invoke(CustomerOrderData $data, int $deliveryFee): Order
    {
        $existing = $this->findExistingByKey($data);

        if ($existing !== null) {
            return $existing;
        }

        if ($data->items === []) {
            throw ValidationException::withMessages([
                'items' => 'Pesanan harus memiliki minimal satu item.',
            ]);
        }

        try {
            return DB::transaction(function () use ($data, $deliveryFee): Order {
                OrderRequestLock::acquire($data->branchId, $data->idempotencyKey);
                $branch = Branch::query()->sharedLock()->find($data->branchId);
                $existing = $this->findExistingByKey($data, lock: true);

                if ($existing !== null) {
                    return $existing;
                }

                $branch = OpeningHours::ensureOrderable($branch);

                $pricedItems = ($this->priceOrderItems)($data->branchId, $data->items);
                $subtotal = array_sum(array_column($pricedItems, 'line_total'));

                $order = Order::create([
                    'order_number' => ($this->generateOrderNumber)($branch),
                    'branch_id' => $data->branchId,
                    'placed_by_id' => null,
                    'customer_id' => $data->customerId,
                    'shift_id' => null,
                    'channel' => $data->fulfillment === 'delivery' ? OrderChannel::Delivery : OrderChannel::Takeaway,
                    'customer_name' => $data->customerName,
                    'customer_phone' => $data->customerPhone,
                    'note' => $data->note,
                    'status' => OrderStatus::Queued,
                    'payment_status' => PaymentStatus::Unpaid,
                    'subtotal' => $subtotal,
                    'delivery_fee' => $deliveryFee,
                    'total' => $subtotal + $deliveryFee,
                    'delivery_address' => $data->deliveryAddress,
                    'delivery_area_id' => $data->deliveryAreaId,
                    'courier_name' => $data->courierName,
                    'courier_service' => $data->courierService,
                    'public_token' => (string) Str::uuid(),
                    'idempotency_key' => $data->idempotencyKey,
                    'request_fingerprint' => OrderRequestFingerprint::forCustomer($data),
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
                    'actor_id' => null,
                ]);

                ($this->writeAuditLog)(null, 'order.created', $order, [], $this->snapshot($order));

                // Sama seperti jalur POS (CreateOrder): order customer juga harus
                // di-broadcast agar layar dapur/pos tahu ada pesanan masuk.
                event(new OrderCreated($order));

                return $order->load(['items.modifiers', 'statusEvents']);
            });
        } catch (QueryException $exception) {
            if ($this->isIdempotencyViolation($exception)) {
                $existing = $this->findExistingByKey($data);

                if ($existing !== null) {
                    return $existing;
                }
            }

            throw $exception;
        }
    }

    public function preflight(CustomerOrderData $data): ?Order
    {
        $existing = $this->findExistingByKey($data);

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(function () use ($data): ?Order {
            OrderRequestLock::acquire($data->branchId, $data->idempotencyKey);
            $branch = Branch::query()->sharedLock()->find($data->branchId);
            $existing = $this->findExistingByKey($data);

            if ($existing === null) {
                OpeningHours::ensureOrderable($branch);
            }

            return $existing;
        });
    }

    private function findExistingByKey(CustomerOrderData $data, bool $lock = false): ?Order
    {
        $query = Order::query()
            ->where('branch_id', $data->branchId)
            ->where('idempotency_key', $data->idempotencyKey);

        if ($lock) {
            $query->lockForUpdate();
        }

        $order = $query->first();

        if ($order === null) {
            return null;
        }

        if ($order->public_token === null
            || $order->customer_id !== $data->customerId
            || ($data->customerId === null
                && PhoneNumber::normalize((string) $order->customer_phone) !== PhoneNumber::normalize($data->customerPhone))
            || ($order->request_fingerprint !== null
                && $order->request_fingerprint !== OrderRequestFingerprint::forCustomer($data))) {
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
     * Snapshot audit: tanpa phone/alamat/token (PII dikecualikan).
     *
     * @return array<string, mixed>
     */
    private function snapshot(Order $order): array
    {
        $order->loadMissing(['items.modifiers']);

        return [
            'order_number' => $order->order_number,
            'branch_id' => $order->branch_id,
            'channel' => $order->channel->value,
            'customer_name' => $order->customer_name,
            'note' => $order->note,
            'status' => $order->status->value,
            'payment_status' => $order->payment_status->value,
            'subtotal' => $order->subtotal,
            'delivery_fee' => $order->delivery_fee,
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
