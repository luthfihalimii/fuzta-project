<?php

namespace App\Modules\Delivery\Actions;

use App\Modules\Delivery\Clients\BiteshipClient;
use App\Modules\Ordering\Enums\OrderChannel;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

/**
 * Buat order kurir Biteship untuk pesanan delivery yang sudah paid.
 *
 * Idempotent: tolak ganda bila `biteship_order_id` sudah tersimpan (retry
 * job / repeat event tidak boleh membuat dua order kurir). Gagal provider →
 * `delivery_status = failed` + log (tanpa PII) agar owner bisa retry manual;
 * order tidak dirusak (tetap paid/ready, tidak pernah selesai otomatis).
 */
class CreateBiteshipShipment
{
    private const FALLBACK_WEIGHT_GRAMS = 500;

    public function __construct(
        private readonly BiteshipClient $biteship,
        private readonly HandleBiteshipWebhook $applyStatus,
    ) {}

    public static function canRetry(Order $order): bool
    {
        return $order->channel === OrderChannel::Delivery
            && $order->status === OrderStatus::Ready
            && $order->payment_status === PaymentStatus::Paid
            && ! $order->shipment_claim_until?->isFuture()
            && self::hasFunds($order)
            && ($order->biteship_order_id === null
                ? in_array($order->delivery_status, ['failed', 'booking_unknown'], true)
                : $order->delivery_status === 'status_unknown');
    }

    private static function hasFunds(Order $order): bool
    {
        // Tetap periksa status booking yang sudah ada, meski dana sudah dikembalikan.
        return $order->biteship_order_id !== null || $order->payment?->refundableAmount() > 0;
    }

    public function __invoke(Order $order): void
    {
        $now = now()->startOfSecond();
        $claimUntil = $now->copy()->addSeconds(60);
        $claimed = DB::transaction(function () use ($order, $now, $claimUntil): int {
            $locked = Order::query()->lockForUpdate()->find($order->id);
            if (! $locked || ! self::hasFunds($locked)) {
                return 0;
            }

            return Order::query()->whereKey($order->id)
                ->where('channel', OrderChannel::Delivery)
                ->where('status', OrderStatus::Ready)
                ->where('payment_status', PaymentStatus::Paid)
                ->where(fn ($query) => $query->whereNull('biteship_order_id')->orWhere('delivery_status', 'status_unknown'))
                ->whereNotNull('delivery_area_id')->where('delivery_area_id', '!=', '')
                ->where(fn ($query) => $query->whereNull('shipment_claim_until')->orWhere('shipment_claim_until', '<=', $now))
                ->update(['shipment_claim_until' => $claimUntil]);
        });

        if ($claimed !== 1) {
            return;
        }

        $claim = Order::query()->whereKey($order->id)->where('shipment_claim_until', $claimUntil);
        try {
            $order->refresh();
            if ($order->biteship_order_id === null) {
                if ($claim->update($this->book($order)) !== 1) {
                    return;
                }
                $order->refresh();
            }

            if ($order->delivery_status === 'status_unknown' && $order->biteship_order_id !== null) {
                try {
                    $status = $this->biteship->retrieveOrderStatus($order->biteship_order_id, $order->order_number);
                } catch (RuntimeException) {
                    Log::warning('Status booking Biteship belum dapat dikonfirmasi.', ['order_id' => $order->id]);

                    return;
                }
                ($this->applyStatus)($status);
            }
        } finally {
            $claim->update(['shipment_claim_until' => null]);
        }
    }

    /** @return array<string, string|null> */
    private function book(Order $order): array
    {
        $order->loadMissing(['branch', 'items.product']);
        $branch = $order->branch;

        // Tanpa area cabang payload pasti ditolak provider — tandai failed
        // tanpa memanggil API (log hanya order_id + reason, tanpa PII).
        if ($branch->delivery_area_id === null || $branch->delivery_area_id === '') {
            Log::warning('Pembuatan shipment Biteship gagal (cabang tanpa delivery_area_id).', [
                'order_id' => $order->id,
                'reason' => 'branch_delivery_area_missing',
            ]);

            return ['delivery_status' => 'failed'];
        }

        $payload = [
            'reference_id' => $order->order_number,
            'shipper_contact_name' => (string) config('services.biteship.shipper_name', ''),
            'shipper_contact_phone' => (string) config('services.biteship.shipper_phone', ''),
            'shipper_contact_email' => (string) config('services.biteship.shipper_email', ''),
            'origin_contact_name' => (string) $branch->name,
            'origin_contact_phone' => (string) $branch->phone,
            'origin_address' => (string) $branch->address,
            'origin_area_id' => $branch->delivery_area_id,
            'destination_contact_name' => (string) $order->customer_name,
            'destination_contact_phone' => (string) $order->customer_phone,
            'destination_address' => (string) $order->delivery_address,
            'destination_area_id' => $order->delivery_area_id,
            'courier_company' => $order->courier_name,
            'courier_type' => $order->courier_service,
            'delivery_type' => 'now',
            'order_note' => $order->note,
            'items' => $order->items->map(static function (array|object $item): array {
                $weight = (int) ($item->product->weight_grams ?? 0) ?: self::FALLBACK_WEIGHT_GRAMS;

                return [
                    'name' => (string) $item->product_name,
                    'value' => (int) $item->line_total,
                    'quantity' => (int) $item->quantity,
                    'weight' => $weight * (int) $item->quantity,
                    'height' => 10,
                    'length' => 10,
                    'width' => 10,
                ];
            })->all(),
        ];

        try {
            $result = $this->biteship->createOrder($payload);
        } catch (InvalidArgumentException|RuntimeException $e) {
            // Jangan log PII (nomor HP/alamat customer) — hanya order_id +
            // class exception.
            Log::warning('Pembuatan shipment Biteship gagal.', [
                'order_id' => $order->id,
                'exception' => $e::class,
            ]);

            return ['delivery_status' => $e instanceof InvalidArgumentException ? 'failed' : 'booking_unknown'];
        }

        return [
            'biteship_order_id' => $result['id'],
            'tracking_url' => $result['tracking_url'],
            'delivery_status' => $result['recovered'] ? 'status_unknown' : 'requested',
        ];
    }
}
