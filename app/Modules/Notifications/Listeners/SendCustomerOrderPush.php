<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\InboxChanged;
use App\Modules\Notifications\Jobs\SendOrderStatusPush;
use App\Modules\Notifications\Support\FcmClient;
use App\Modules\Ordering\Events\OrderPaymentChanged;
use App\Modules\Ordering\Events\OrderStatusChanged;
use App\Modules\Ordering\Models\Order;
use Illuminate\Support\Facades\DB;

class SendCustomerOrderPush
{
    public const LABELS = [
        'accepted' => 'Pesanan diterima',
        'preparing' => 'Pizza sedang disiapkan',
        'ready' => 'Pesanan siap',
        'shipping' => 'Pesanan sedang dikirim',
        'completed' => 'Pesanan selesai',
        'cancelled' => 'Pesanan dibatalkan',
        'paid' => 'Pembayaran berhasil',
        'failed' => 'Percobaan pembayaran gagal',
        'expired' => 'Tagihan kedaluwarsa',
    ];

    public function handle(OrderStatusChanged|OrderPaymentChanged $event): void
    {
        $this->record($event->order, $event instanceof OrderStatusChanged ? $event->to->value : $event->order->payment_status->value);
    }

    public function record(Order $order, string $kind): void
    {
        if (! $order->customer_id || ! isset(self::LABELS[$kind])) {
            return;
        }

        DB::afterCommit(static function () use ($order, $kind) {
            rescue(static function () use ($order, $kind) {
                $created = DB::table('customer_alerts')->insertOrIgnore([
                    'customer_id' => $order->customer_id, 'order_id' => $order->id,
                    'kind' => $kind, 'created_at' => now(),
                ]);
                if (! $created) {
                    return;
                }
                rescue(static fn () => event(new InboxChanged($order->customer_id)));
                if (in_array($kind, config('notifications.order_push_statuses'), true)
                    && app(FcmClient::class)->configured() && $order->customer?->devices()->exists()) {
                    SendOrderStatusPush::dispatch($order->id, $kind);
                }
            });
        });
    }
}
