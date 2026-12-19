<?php

namespace App\Modules\Customers\Http\Controllers\Api;

use App\Modules\Notifications\Listeners\SendCustomerOrderPush;
use App\Modules\Ordering\Support\CustomerOrderPayload;
use App\Modules\Ordering\Support\CustomerOrderSummaryPayload;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

class InboxController
{
    public function index(Request $request, CustomerOrderSummaryPayload $summary): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $query = DB::table('customer_alerts')->where('customer_id', $customer->id);
        $count = (clone $query)->whereNull('read_at')->count();
        $page = $query->orderByDesc('id')->paginate(20);
        $numbers = $customer->orders()->whereIn('id', $page->pluck('order_id'))->pluck('order_number', 'id');
        $active = $customer->orders()->whereNotIn('status', ['completed', 'cancelled'])->latest('id')->first();

        return response()->json([
            'unread' => $count,
            'active' => $active ? $summary($active) : null,
            'last_page' => $page->lastPage(),
            'notifications' => array_map(fn ($row) => [
                'id' => $row->id, 'title' => SendCustomerOrderPush::LABELS[$row->kind],
                'read' => $row->read_at !== null, 'created_at' => Carbon::parse($row->created_at)->toIso8601String(),
                'order_number' => $numbers[$row->order_id] ?? null,
            ], $page->items()),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $query = DB::table('customer_alerts')->where('customer_id', $customer->id)->where('id', $id);
        $order = $customer->orders()->findOrFail($query->value('order_id'));
        $query->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['token' => $order->public_token])->header('Cache-Control', 'private, no-store');
    }

    public function detail(Request $request, string $token, CustomerOrderPayload $payload): JsonResponse
    {
        $order = $request->attributes->get('customer')->orders()->where('public_token', $token)->firstOrFail();
        $payment = $order->payment;
        $pending = $payment?->status === PaymentStatus::Pending && $order->status->value !== 'cancelled' && $order->payment_status === PaymentStatus::Unpaid;

        return response()->json(['order' => $payload($order),
            'payment_url' => $pending ? $payment->payment_url : null,
            'payment_expires_at' => $pending ? $payment->expires_at?->toIso8601String() : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function authorizeChannel(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $request->validate(['socket_id' => ['required', 'string', 'max:64', 'regex:/^\d+\.\d+$/D']]);
        abort_unless($request->input('channel_name') === 'private-customer.'.$customer->id, 403);
        abort_unless(config('broadcasting.default') === 'reverb', 503);
        $request->setUserResolver(fn () => $customer);

        return response()->json(Broadcast::auth($request));
    }
}
