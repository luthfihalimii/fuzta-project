<?php

namespace App\Modules\Ordering\Models;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Customers\Models\Customer;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Ordering\Enums\OrderChannel;
use App\Modules\Ordering\Enums\OrderStatus;
use App\Modules\Payments\Enums\PaymentStatus;
use App\Modules\Payments\Models\Payment;
use App\Modules\Shifts\Models\CashierShift;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'order_number',
    'branch_id',
    'placed_by_id',
    'customer_id',
    'shift_id',
    'channel',
    'table_number',
    'customer_name',
    'note',
    'status',
    'payment_status',
    'subtotal',
    'total',
    'accepted_at',
    'idempotency_key',
    'request_fingerprint',
    'public_token',
    'customer_phone',
    'delivery_address',
    'delivery_area_id',
    'delivery_fee',
    'biteship_order_id',
    'courier_name',
    'courier_service',
    'delivery_status',
    'tracking_url',
])]
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /** @return MorphMany<StockMovement, $this> */
    public function stockConsumptions(): MorphMany
    {
        return $this->morphMany(StockMovement::class, 'reference')
            ->where('type', StockMovementType::Consumption);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'channel' => OrderChannel::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'integer',
            'total' => 'integer',
            'delivery_fee' => 'integer',
            'complete_recipe_coverage' => 'boolean',
            'doku_requested_at' => 'immutable_datetime',
            'shipment_claim_until' => 'immutable_datetime',
            'doku_claim_until' => 'immutable_datetime',
            'doku_due_minutes' => 'integer',
            'customer_id' => 'integer',
            'accepted_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by_id');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<CashierShift, $this>
     */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CashierShift::class, 'shift_id');
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<OrderStatusEvent, $this>
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class);
    }

    /**
     * @return HasOne<Payment, $this>
     */
    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function canBeCancelled(): bool
    {
        return $this->status === OrderStatus::Queued
            && $this->payment_status === PaymentStatus::Unpaid;
    }

    /**
     * @param  Builder<Order>  $query
     * @return Builder<Order>
     */
    public function scopeVisibleToKitchen(Builder $query, ?int $branchId = null): Builder
    {
        return $query
            ->when($branchId !== null, fn (Builder $query) => $query->where('branch_id', $branchId))
            ->where('payment_status', PaymentStatus::Paid)
            ->where('status', '!=', OrderStatus::Cancelled);
    }
}
