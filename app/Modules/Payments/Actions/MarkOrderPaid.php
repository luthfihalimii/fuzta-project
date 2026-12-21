<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderPaymentChanged;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Shifts\Actions\ResolveOpenShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarkOrderPaid
{
    public function __construct(
        private readonly WriteAuditLog $writeAuditLog,
        private readonly ResolveOpenShift $resolveOpenShift,
    ) {}

    public function __invoke(
        Order $order,
        User $actor,
        PaymentMethod $method,
        ?int $cashReceived = null,
        ?int $qrisAmount = null,
    ): Payment {
        return DB::transaction(function () use ($order, $actor, $method, $cashReceived, $qrisAmount): Payment {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $existing = $locked->payment()->first();

            if ($locked->doku_request_id !== null
                || ($existing !== null && $existing->status === PaymentStatus::Pending && $existing->provider !== null)) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan menunggu pembayaran online.',
                ]);
            }

            if ($existing !== null && $existing->status === PaymentStatus::Voided) {
                throw ValidationException::withMessages([
                    'order' => 'Pembayaran sudah dibatalkan.',
                ]);
            }

            if ($existing !== null) {
                return $existing;
            }

            if ($locked->status === OrderStatus::Cancelled || $locked->payment_status === PaymentStatus::Voided) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan yang dibatalkan tidak dapat dibayar.',
                ]);
            }

            if ($locked->payment_status !== PaymentStatus::Unpaid) {
                throw ValidationException::withMessages([
                    'order' => 'Status pembayaran pesanan tidak valid.',
                ]);
            }

            $shift = ($this->resolveOpenShift)($actor, $locked->branch_id, lockForShare: true);

            if ($method === PaymentMethod::Split) {
                if ($qrisAmount === null || $qrisAmount < 1 || $qrisAmount >= $locked->total || $cashReceived === null) {
                    throw ValidationException::withMessages(['qris_amount' => 'Isi kedua pembayaran. QRIS harus kurang dari total.']);
                }
            } elseif ($qrisAmount !== null || $method === PaymentMethod::DokuQris) {
                throw ValidationException::withMessages(['method' => 'Metode pembayaran tidak valid.']);
            }

            $cashDue = $locked->total - ($qrisAmount ?? 0);
            if ($method !== PaymentMethod::QrisStatic) {
                if ($cashReceived !== null && ($cashReceived < 0 || $cashReceived < $cashDue)) {
                    throw ValidationException::withMessages([
                        'cash_received' => 'Uang diterima kurang dari total pesanan.',
                    ]);
                }
            } elseif ($cashReceived !== null) {
                throw ValidationException::withMessages([
                    'cash_received' => 'Pembayaran QRIS tidak memakai uang tunai.',
                ]);
            }

            $change = $cashReceived !== null
                ? $cashReceived - $cashDue
                : null;

            $payment = Payment::create([
                'order_id' => $locked->id,
                'shift_id' => $shift->id,
                'method' => $method,
                'amount' => $locked->total,
                'qris_amount' => $qrisAmount,
                'cash_received' => $cashReceived,
                'change_amount' => $change,
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
            ]);

            $locked->update([
                'payment_status' => PaymentStatus::Paid,
            ]);

            $payment->events()->create([
                'type' => PaymentEventType::Paid,
                'amount' => $payment->amount,
                'actor_id' => $actor->id,
            ]);

            ($this->writeAuditLog)(
                $actor,
                'order.paid',
                $locked,
                ['payment_status' => PaymentStatus::Unpaid->value],
                [
                    'payment_status' => PaymentStatus::Paid->value,
                    'payment_id' => $payment->id,
                    'method' => $method->value,
                    'amount' => $payment->amount,
                    'qris_amount' => $qrisAmount,
                    'cash_received' => $payment->cash_received,
                    'change_amount' => $payment->change_amount,
                ],
            );

            event(new OrderPaymentChanged($locked));

            return $payment;
        });
    }
}
