<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Branches\Models\Branch;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['branch_id', 'ingredient_id', 'quantity'])]
class StockBalance extends Model
{
    /** @use HasFactory<StockBalanceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function availableQuantity(?int $excludingOrder = null): int
    {
        $reserved = StockReservation::query()->where('stock_balance_id', $this->id)
            ->whereNull('released_at')
            ->when($excludingOrder !== null, fn ($query) => $query->where('order_id', '!=', $excludingOrder))
            ->sum('quantity');

        return $this->quantity - (int) $reserved;
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Ingredient, $this>
     */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }
}
