<?php

namespace App\Modules\Notifications\Jobs;

use App\Modules\Notifications\Listeners\SendCustomerOrderPush;
use App\Modules\Notifications\Support\FcmClient;
use App\Modules\Ordering\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SendOrderStatusPush implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public int $orderId,
        public string $toStatus,
    ) {}

    public function handle(FcmClient $fcm): void
    {
        if (! $fcm->configured()) {
            return;
        }

        $order = Order::query()->with('customer.devices')->find($this->orderId);

        if ($order === null || $order->customer_id === null || $order->customer === null) {
            return;
        }

        $kind = $this->toStatus;
        if (! $order->customer->is_active || ! in_array($kind, config('notifications.order_push_statuses'), true)) {
            return;
        }
        $id = DB::table('customer_alerts')->where('order_id', $order->id)->where('kind', $kind)->value('id');
        if (! $id) {
            return;
        }
        $title = SendCustomerOrderPush::LABELS[$kind].' · '.$order->order_number;
        $data = ['type' => 'order_status', 'alert_id' => (string) $id, 'status' => $kind];
        foreach ($order->customer->devices as $device) {
            if ($device->customer_token_id !== null && ! DB::table('customer_tokens')
                ->where('customer_id', $order->customer_id)->where('id', $device->customer_token_id)->where('expires_at', '>', now())->exists()) {
                continue;
            }

            $key = "push:$id:$device->id";
            if (Cache::has($key)) {
                continue;
            }
            // Perangkat lama membuka pesanan dengan token. Aplikasi baru wajib membuka notifikasi lewat akun.
            $payload = $device->customer_token_id === null ? $data + ['order_token' => $order->public_token, 'order_number' => $order->order_number] : $data;
            if (! $fcm->send($device->token, $title, 'Buka aplikasi untuk melihat detail pesanan.', $payload)) {
                $order->customer->devices()->whereKey($device->id)->delete();
            } else {
                Cache::put($key, true, now()->addDay());
            }
        }
    }
}
