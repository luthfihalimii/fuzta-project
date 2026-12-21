<?php

namespace App\Modules\Payments\Models;

use App\Modules\Ordering\Models\Order;
use App\Modules\Payments\Enums\PaymentEventType;
use App\Modules\Payments\Enums\PaymentMethod;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Shifts\Models\CashierShift;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'order_id',
    'shift_id',
    'method',
    'amount',
    'qris_amount',
    'cash_received',
    'change_amount',
    'status',
    'paid_at',
    'voided_at',
    'provider',
    'provider_reference',
    'payment_url',
    'expires_at',
])]
class Payment extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => 'integer',
            'qris_amount' => 'integer',
            'cash_received' => 'integer',
            'change_amount' => 'integer',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<CashierShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'shift_id');
    }

    /**
     * @return HasMany<PaymentEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class);
    }

    /** @return HasMany<Refund, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function refundableAmount(): int
    {
        $received = ($this->status === PaymentStatus::Paid ? $this->amount : 0)
            + (int) $this->events->where('type', PaymentEventType::LatePaid)->sum('amount');

        return max(0, $received - (int) $this->refunds->sum('amount'));
    }

    public function refundableAmountAt(CarbonInterface $at): int
    {
        $balance = 0;
        $lowest = null;
        foreach ($this->receiptTimeline() as $entry) {
            if ($entry['at']->greaterThan($at)) {
                $lowest = min($lowest ?? $balance, $balance);
            }
            $balance += $entry['amount'];
        }

        return max(0, min($lowest ?? $balance, $balance));
    }

    public function unreconciledLateAmount(): int
    {
        $outstanding = 0;
        foreach ($this->receiptTimeline() as $entry) {
            // Refund mengurangi dana tambahan yang sudah tercatat sebelum menyentuh penjualan utama.
            if ($entry['extra'] || $entry['amount'] < 0) {
                $outstanding = max(0, $outstanding + $entry['amount']);
            }
        }

        return $outstanding;
    }

    /** @return list<array{at: CarbonInterface, amount: int, extra: bool}> */
    private function receiptTimeline(): array
    {
        $entries = [];
        if ($this->status === PaymentStatus::Paid) {
            $paidAt = $this->paid_at ?? $this->created_at ?? throw new \LogicException('Waktu pembayaran tidak tersedia.');
            $entries[] = ['at' => $paidAt, 'amount' => $this->amount, 'extra' => false];
        }
        foreach ($this->events->where('type', PaymentEventType::LatePaid) as $event) {
            $amount = $event->amount ?? throw new \LogicException('Nominal pembayaran terlambat tidak tersedia.');
            $entries[] = ['at' => $event->created_at, 'amount' => $amount, 'extra' => true];
        }
        foreach ($this->refunds as $refund) {
            $entries[] = ['at' => $refund->refunded_at, 'amount' => -$refund->amount, 'extra' => false];
        }

        usort($entries, static fn (array $a, array $b) => ($a['at'] <=> $b['at']) ?: (($a['amount'] < 0) <=> ($b['amount'] < 0)));

        return $entries;
    }
}
