<?php

namespace App\Modules\Ordering\Actions;

use App\Models\User;
use App\Modules\Identity\Actions\WriteAuditLog;
use App\Modules\Inventory\Actions\ReverseOrderConsumption;
use App\Modules\Inventory\Models\StockReservation;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Ordering\Events\OrderPaymentChanged;
use App\Modules\Ordering\Events\OrderStatusChanged;
use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class VoidOrder
{
    public function __construct(
        private readonly WriteAuditLog $writeAuditLog,
        private readonly ReverseOrderConsumption $reverseOrderConsumption,
    ) {}

    public function __invoke(Order $order, User $actor, string $reason, ?string $stockDisposition = null, ?string $stockReason = null): void
    {
        DB::transaction(function () use ($order, $actor, $reason, $stockDisposition, $stockReason): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->payment_status !== PaymentStatus::Paid) {
                throw ValidationException::withMessages([
                    'order' => 'Hanya pesanan lunas yang dapat di-void.',
                ]);
            }

            if ($locked->status === OrderStatus::Completed) {
                throw ValidationException::withMessages([
                    'order' => 'Pesanan sudah selesai. Gunakan pencatatan refund.',
                ]);
            }

            $payment = $locked->payment()->first();

            if ($payment?->refunds()->exists()) {
                throw ValidationException::withMessages([
                    'order' => 'Pembayaran sudah memiliki catatan refund.',
                ]);
            }

            if ($payment !== null && $payment->provider !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Pembayaran online tidak dapat di-void. Refund manual lewat dashboard DOKU.',
                ]);
            }

            if ($payment?->shift_id !== null && $payment->shift()->sharedLock()->first()?->closed_at !== null) {
                throw ValidationException::withMessages([
                    'order' => 'Pembayaran pada shift yang sudah ditutup tidak dapat di-void. Gunakan modul refund.',
                ]);
            }

            $from = $locked->status;
            $hasConsumedStock = $locked->stockConsumptions()->exists();
            if ($hasConsumedStock && ! in_array($stockDisposition, ['keep_consumed', 'return_stock'], true)) {
                throw ValidationException::withMessages(['stock_disposition' => 'Pilih perlakuan stok yang sudah dipakai.']);
            }
            if ($stockDisposition === 'return_stock' && (! $hasConsumedStock || blank($stockReason))) {
                throw ValidationException::withMessages(['stock_reason' => 'Pengembalian stok memerlukan konsumsi tercatat dan alasan.']);
            }

            $locked->update([
                'status' => OrderStatus::Cancelled,
                'payment_status' => PaymentStatus::Voided,
            ]);
            StockReservation::releaseFor($locked);

            if ($payment !== null) {
                $payment->update([
                    'status' => PaymentStatus::Voided,
                    'voided_at' => now(),
                ]);

                $payment->events()->create([
                    'type' => PaymentEventType::Voided,
                    'amount' => $payment->amount,
                    'actor_id' => $actor->id,
                    'reason' => $reason,
                ]);
            }

            if ($from !== OrderStatus::Cancelled) {
                $locked->statusEvents()->create([
                    'from_status' => $from,
                    'to_status' => OrderStatus::Cancelled,
                    'actor_id' => $actor->id,
                    'note' => $reason,
                ]);
            }

            if ($stockDisposition === 'return_stock') {
                ($this->reverseOrderConsumption)($locked, $actor, (string) $stockReason);
            }

            ($this->writeAuditLog)(
                $actor,
                'order.voided',
                $locked,
                [
                    'status' => $from->value,
                    'payment_status' => PaymentStatus::Paid->value,
                ],
                [
                    'status' => OrderStatus::Cancelled->value,
                    'payment_status' => PaymentStatus::Voided->value,
                    'stock_disposition' => $hasConsumedStock ? $stockDisposition : null,
                    'stock_reason' => $stockDisposition === 'return_stock' ? $stockReason : null,
                ],
                $reason,
            );

            if ($from !== OrderStatus::Cancelled) {
                event(new OrderStatusChanged($locked, $from, OrderStatus::Cancelled));
            }

            event(new OrderPaymentChanged($locked));
        });
    }
}
