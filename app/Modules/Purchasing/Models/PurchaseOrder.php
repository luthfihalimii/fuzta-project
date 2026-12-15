<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Branches\Models\Branch;
use App\Modules\Purchasing\Enums\PurchaseOrderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['branch_id', 'supplier_id', 'created_by', 'idempotency_key', 'status', 'total', 'approved_at', 'cancel_reason'])]
class PurchaseOrder extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['status' => PurchaseOrderStatus::class, 'total' => 'integer', 'approved_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<PurchaseOrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    /** @return BelongsToMany<Purchase, $this> */
    public function receipts(): BelongsToMany
    {
        return $this->belongsToMany(Purchase::class, 'purchase_order_receipts');
    }
}
