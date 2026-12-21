<?php

namespace App\Modules\Payments\Actions;

use App\Models\User;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderStatusChanged;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordRefund
{
    public function __construct(private readonly WriteAuditLog $audit) {}

    public function __invoke(
        Order $order,
        User $owner,
        int $amount,
        string $reference,
        string $reason,
        ?CarbonImmutable $refundedAt = null,
        ?int $qrisAmount = null,
    ): Refund {
        abort_unless($owner->is_active && $owner->isOwner() && $owner->hasBranchAccess($order->branch_id), 403);

        return DB::transaction(function () use ($order, $owner, $amount, $reference, $reason, $refundedAt, $qrisAmount): Refund {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $payment = $locked->payment()->lockForUpdate()->first();

            if ($payment === null) {
                throw ValidationException::withMessages(['amount' => 'Belum ada pembayaran yang bisa direfund.']);
            }

            $existing = $payment->refunds()->where('reference', $reference)->first();
            if ($existing !== null) {
                abort_if($existing->amount !== $amount || $existing->qris_amount !== $qrisAmount || $existing->reason !== $reason
                    || ($refundedAt !== null && ! $existing->refunded_at->copy()->startOfMinute()->equalTo($refundedAt)),
                    409, 'Referensi refund sudah digunakan.');

                return $existing;
            }

            $remaining = $payment->refundableAmount();
            if ($amount < 1 || $amount > $remaining) {
                throw ValidationException::withMessages(['amount' => 'Nominal melebihi dana yang masih bisa direfund.']);
            }

            if ($remaining === $amount && $locked->shipment_claim_until?->isFuture()) {
                throw ValidationException::withMessages(['amount' => 'Pemesanan kurir sedang berlangsung. Periksa statusnya sebelum refund penuh.']);
            }

            if ($payment->qris_amount !== null) {
                $qrisLeft = $payment->qris_amount - $payment->refunds->sum('qris_amount');
                if ($qrisAmount === null || $qrisAmount < 0 || $qrisAmount > min($amount, $qrisLeft)
                    || $amount - $qrisAmount > $remaining - $qrisLeft) {
                    throw ValidationException::withMessages(['qris_amount' => 'Periksa porsi refund tunai dan QRIS.']);
                }
            } elseif ($qrisAmount !== null) {
                throw ValidationException::withMessages(['qris_amount' => 'Porsi QRIS khusus pembayaran gabungan.']);
            }

            // Bukti dimasukkan hingga menit. Catat di akhir menit, maksimal waktu sekarang.
            $now = now()->toImmutable();
            $effectiveAt = $refundedAt?->endOfMinute()->startOfSecond()->min($now) ?? $now;
            if ($refundedAt?->greaterThan($now) || $amount > $payment->refundableAmountAt($effectiveAt)) {
                throw ValidationException::withMessages(['refunded_at' => 'Dana belum cukup pada waktu refund tersebut.']);
            }

            $refund = $payment->refunds()->create([
                'actor_id' => $owner->id,
                'amount' => $amount,
                'qris_amount' => $qrisAmount,
                'reference' => $reference,
                'reason' => $reason,
                'refunded_at' => $effectiveAt,
            ]);

            ($this->audit)($owner, 'payment.refund_recorded', $refund, [
                'remaining' => $remaining,
            ], [
                'order_id' => $locked->id,
                'payment_id' => $payment->id,
                'amount' => $amount,
                'qris_amount' => $qrisAmount,
                'remaining' => $remaining - $amount,
            ]);

            if ($remaining === $amount && in_array($locked->status, [OrderStatus::Queued, OrderStatus::Accepted], true)) {
                $from = $locked->status;
                $locked->update(['status' => OrderStatus::Cancelled]);
                StockReservation::releaseFor($locked);
                $locked->statusEvents()->create([
                    'from_status' => $from,
                    'to_status' => OrderStatus::Cancelled,
                    'actor_id' => $owner->id,
                    'note' => 'Refund penuh sebelum persiapan.',
                ]);
                DB::afterCommit(static fn () => OrderStatusChanged::dispatch($locked, $from, OrderStatus::Cancelled));
            }

            return $refund;
        });
    }
}
