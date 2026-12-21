<?php

namespace App\Modules\Payments\Actions;

use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Clients\DokuClient;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\DokuInvoiceAttempt;
use App\Modules\Payments\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class CreateDokuPayment
{
    private const CLAIM_SECONDS = 30;

    public function __construct(
        private readonly DokuClient $doku,
        private readonly SettleDokuPayment $settle,
    ) {}

    public static function configured(): bool
    {
        return filled(config('services.doku.client_id')) && filled(config('services.doku.secret_key'));
    }

    public function __invoke(Order $order): ?Payment
    {
        $claim = DB::transaction(function () use ($order): Order|Payment|null {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->ensureNotCancelled($locked);
            $payment = $locked->payment()->first();

            if ($locked->payment_status === PaymentStatus::Paid
                || ($payment !== null && ! $this->needsNewInvoice($payment))) {
                return $payment;
            }

            if ($locked->doku_claim_until?->isFuture()) {
                throw new RuntimeException('Invoice DOKU sedang dibuat.');
            }

            if (! self::configured()) {
                throw new RuntimeException('DOKU belum dikonfigurasi.');
            }

            $now = now()->toImmutable()->startOfSecond();
            if ($locked->doku_request_id === null) {
                $locked->forceFill([
                    'doku_request_id' => (string) Str::uuid(),
                    'doku_requested_at' => $now,
                    'doku_due_minutes' => (int) config('services.doku.payment_due_minutes', 30),
                ]);
            }

            if ($locked->doku_requested_at->addMinutes($locked->doku_due_minutes)->lessThanOrEqualTo($now)) {
                throw new RuntimeException('Status invoice DOKU perlu diperiksa sebelum penerbitan ulang.');
            }

            $locked->forceFill(['doku_claim_until' => $now->addSeconds(self::CLAIM_SECONDS)])->save();

            return $locked;
        });

        if (! $claim instanceof Order) {
            return $claim;
        }

        try {
            $attempt = $this->prepareAttempt($claim);
            if ($attempt === null) {
                return $claim->payment()->first();
            }

            $invoice = $this->doku->createPayment(
                $claim,
                $attempt->invoice_number,
                $claim->doku_request_id,
                $claim->doku_due_minutes,
                $claim->doku_requested_at,
            );

            return DB::transaction(function () use ($claim, $invoice): ?Payment {
                $locked = Order::query()->lockForUpdate()->findOrFail($claim->id);
                $this->ensureNotCancelled($locked);
                $payment = $locked->payment()->first();

                if ($locked->payment_status === PaymentStatus::Paid) {
                    return $payment;
                }

                $this->ensureOwnsClaim($locked, $claim);

                $payment = $locked->payment()->updateOrCreate([], [
                    'method' => PaymentMethod::DokuQris,
                    'amount' => $locked->total,
                    'status' => PaymentStatus::Pending,
                    'provider' => 'doku',
                    'provider_reference' => $invoice['invoice_number'],
                    'payment_url' => $invoice['payment_url'],
                    'expires_at' => $invoice['expires_at'],
                ]);

                $locked->forceFill([
                    'doku_request_id' => null,
                    'doku_requested_at' => null,
                    'doku_claim_until' => null,
                    'doku_due_minutes' => null,
                ])->save();

                return $payment;
            });
        } finally {
            Order::query()->whereKey($claim->id)
                ->where('doku_request_id', $claim->doku_request_id)
                ->where('doku_claim_until', $claim->doku_claim_until)
                ->update(['doku_claim_until' => null]);
        }
    }

    private function prepareAttempt(Order $claim): ?DokuInvoiceAttempt
    {
        $existing = DokuInvoiceAttempt::query()->firstWhere('request_id', $claim->doku_request_id);
        if ($existing !== null) {
            return $existing;
        }

        $previous = $claim->payment()->first()?->provider_reference;
        if ($previous !== null) {
            $status = $this->doku->checkPayment($previous);
            if ($status['status'] === 'SUCCESS' && $status['amount'] === $claim->total) {
                ($this->settle)($previous, $status['amount']);

                return null;
            }

            if ($status['status'] !== 'EXPIRED' || ($status['amount'] !== null && $status['amount'] !== $claim->total)) {
                throw new RuntimeException('Invoice lama masih memerlukan rekonsiliasi DOKU.');
            }
        }

        return DB::transaction(function () use ($claim, $previous): ?DokuInvoiceAttempt {
            $locked = Order::query()->lockForUpdate()->findOrFail($claim->id);
            $this->ensureNotCancelled($locked);

            if ($locked->payment_status === PaymentStatus::Paid) {
                return null;
            }

            $this->ensureOwnsClaim($locked, $claim);

            if ($previous !== null) {
                DokuInvoiceAttempt::query()->firstOrCreate(
                    ['invoice_number' => $previous],
                    ['order_id' => $locked->id],
                );
            }

            return DokuInvoiceAttempt::query()->create([
                'order_id' => $locked->id,
                'request_id' => $locked->doku_request_id,
                'invoice_number' => $previous === null
                    ? $locked->order_number
                    : 'PF-'.str_replace('-', '', $locked->doku_request_id),
            ]);
        });
    }

    private function ensureOwnsClaim(Order $locked, Order $claim): void
    {
        if ($locked->doku_request_id !== $claim->doku_request_id
            || ! $locked->doku_claim_until?->equalTo($claim->doku_claim_until)) {
            throw new RuntimeException('Penerbitan invoice DOKU sedang dipulihkan.');
        }
    }

    private function needsNewInvoice(Payment $payment): bool
    {
        return $payment->status === PaymentStatus::Pending
            && ($payment->payment_url === null || $payment->expires_at === null || $payment->expires_at->isPast());
    }

    private function ensureNotCancelled(Order $order): void
    {
        if ($order->status === OrderStatus::Cancelled) {
            throw ValidationException::withMessages(['order' => 'Pesanan sudah dibatalkan.']);
        }
    }
}
