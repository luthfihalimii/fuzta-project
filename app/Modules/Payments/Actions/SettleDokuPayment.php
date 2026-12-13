<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderPaymentChanged;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\DokuInvoiceAttempt;
use App\Modules\Payments\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class SettleDokuPayment
{
    public function __construct(
        private readonly WriteAuditLog $writeAuditLog,
    ) {}

    public function __invoke(string $invoiceNumber, int $amount): void
    {
        DB::transaction(function () use ($invoiceNumber, $amount): void {
            $orderId = DokuInvoiceAttempt::query()->where('invoice_number', $invoiceNumber)->value('order_id')
                ?? Payment::query()->where('provider', 'doku')->where('provider_reference', $invoiceNumber)->value('order_id')
                ?? Order::query()->where('order_number', $invoiceNumber)->value('id');

            if ($orderId === null) {
                throw ValidationException::withMessages(['order' => 'Tagihan tidak dikenal.']);
            }

            // Penerbitan invoice, void, refund, dan webhook mengambil lock order terlebih dahulu.
            $order = Order::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
            $payment = $order->payment()->lockForUpdate()->first();
            $attempt = DokuInvoiceAttempt::query()
                ->where('order_id', $order->id)
                ->firstWhere('invoice_number', $invoiceNumber);

            if (! $this->matchesOrder($order, $payment, $attempt, $invoiceNumber)) {
                throw ValidationException::withMessages(['order' => 'Tagihan tidak dikenal.']);
            }
            if ($amount !== $order->total) {
                Log::warning('DOKU webhook nominal tidak cocok dengan total order.', [
                    'order_id' => $order->id, 'invoice_number' => $invoiceNumber,
                    'expected' => $order->total, 'received' => $amount,
                ]);

                throw ValidationException::withMessages(['order' => 'Nominal pembayaran tidak sesuai.']);
            }

            if ($attempt?->succeeded_at !== null) {
                return;
            }

            $cancelled = $order->status === OrderStatus::Cancelled || $payment?->status === PaymentStatus::Voided;
            $payment ??= $order->payment()->create([
                'method' => PaymentMethod::DokuQris,
                'amount' => $amount,
                'provider' => 'doku',
                'provider_reference' => $invoiceNumber,
                'status' => $cancelled ? PaymentStatus::Voided : PaymentStatus::Pending,
                'voided_at' => $cancelled ? now() : null,
            ]);

            if ($payment->status === PaymentStatus::Paid
                && ($attempt === null || $payment->provider_reference === $invoiceNumber)) {
                return;
            }

            if ($cancelled || $payment->status === PaymentStatus::Paid) {
                if ($attempt === null && $payment->events()->where('type', PaymentEventType::LatePaid)->exists()) {
                    return;
                }

                $attempt?->update(['succeeded_at' => now()]);
                $this->recordExtraReceipt($order, $payment, $invoiceNumber, $amount, $cancelled);
                if ($order->doku_request_id !== null
                    && ($attempt?->request_id === $order->doku_request_id
                        || ($attempt === null && $invoiceNumber === $order->order_number))) {
                    $this->clearCurrentRequest($order);
                }

                return;
            }

            if ($payment->status !== PaymentStatus::Pending) {
                return;
            }

            $attempt?->update(['succeeded_at' => now()]);
            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'provider_reference' => $invoiceNumber,
                'payment_url' => $payment->provider_reference === $invoiceNumber ? $payment->payment_url : null,
            ])->save();

            $order->forceFill(['payment_status' => PaymentStatus::Paid]);
            $this->clearCurrentRequest($order);

            $payment->events()->create([
                'type' => PaymentEventType::Paid,
                'amount' => $amount,
                'actor_id' => null,
            ]);

            ($this->writeAuditLog)(null, 'payment.paid', $order, [
                'payment_status' => PaymentStatus::Unpaid->value,
            ], [
                'payment_status' => PaymentStatus::Paid->value,
                'provider' => $payment->provider,
                'invoice_number' => $invoiceNumber,
                'amount' => $amount,
            ]);

            DB::afterCommit(static fn () => OrderPaymentChanged::dispatch($order));
        });
    }

    private function clearCurrentRequest(Order $order): void
    {
        $order->forceFill([
            'doku_request_id' => null,
            'doku_requested_at' => null,
            'doku_claim_until' => null,
            'doku_due_minutes' => null,
        ])->save();
    }

    private function matchesOrder(Order $order, ?Payment $payment, ?DokuInvoiceAttempt $attempt, string $invoice): bool
    {
        if ($payment === null) {
            // Pertahankan callback invoice lama yang mulai terbit sebelum tabel percobaan tersedia.
            return $attempt !== null || ($order->doku_request_id !== null && $order->order_number === $invoice);
        }

        return $payment->provider === 'doku' && ($attempt !== null || $payment->provider_reference === $invoice);
    }

    private function recordExtraReceipt(Order $order, Payment $payment, string $invoice, int $amount, bool $cancelled): void
    {
        $reason = $cancelled
            ? 'Pembayaran diterima setelah pesanan dibatalkan.'
            : 'Invoice DOKU lain berhasil setelah pesanan lunas.';

        $payment->events()->create([
            'type' => PaymentEventType::LatePaid,
            'amount' => $amount,
            'actor_id' => null,
            'reason' => "{$reason} Periksa invoice {$invoice} di DOKU.",
        ]);

        ($this->writeAuditLog)(null, 'payment.late_payment', $payment, [
            'order_status' => $order->status->value,
            'payment_status' => $payment->status->value,
        ], [
            'provider' => $payment->provider,
            'invoice_number' => $invoice,
            'amount' => $amount,
        ]);

        Log::critical($reason, ['payment_id' => $payment->id, 'invoice_number' => $invoice, 'amount' => $amount]);
    }
}
