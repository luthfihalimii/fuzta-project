<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePaymentRequest;
use App\Modules\Ordering\Models\Order;
use App\Modules\Ordering\Support\OrderPayload;
use App\Modules\Payments\Actions\MarkOrderPaid;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Receipt\ReceiptPayload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(
        private readonly OrderPayload $payload,
    ) {}

    public function receipt(Order $order): Response
    {
        $this->authorize('view', $order);

        return Inertia::render('pos/Receipt', [
            'receipt' => ReceiptPayload::fromOrder($order),
        ]);
    }

    public function store(
        StorePaymentRequest $request,
        Order $order,
        MarkOrderPaid $markOrderPaid,
    ): JsonResponse|RedirectResponse {
        $paid = $order->payment_status === PaymentStatus::Paid;
        $this->authorize($paid ? 'view' : 'pay', $order);
        $validated = $request->validated();
        $method = PaymentMethod::from($validated['method']);
        $cashReceived = isset($validated['cash_received']) ? (int) $validated['cash_received'] : null;
        $qrisAmount = isset($validated['qris_amount']) ? (int) $validated['qris_amount'] : null;
        $payment = $paid ? $order->payment : $markOrderPaid(
            $order, $request->user(), $method, $cashReceived, $qrisAmount,
        );

        abort_if($payment?->method !== $method || $payment->cash_received !== $cashReceived
            || $payment->qris_amount !== $qrisAmount, 409, 'Pembayaran sudah tercatat dengan rincian berbeda. Periksa struk.');

        return $this->respond($request, $order->refresh(), $paid ? 'Pesanan sudah dibayar.' : 'Pembayaran berhasil.');
    }

    private function respond(
        Request $request,
        Order $order,
        string $message,
    ): JsonResponse|RedirectResponse {
        if ($this->wantsJson($request)) {
            return response()->json([
                'order' => ($this->payload)($order),
            ]);
        }

        return back()->with('success', $message);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->expectsJson() && ! $request->header('X-Inertia');
    }
}
