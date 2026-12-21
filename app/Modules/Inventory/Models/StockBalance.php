<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Actions\LotLedger;
use Database\Factories\StockBalanceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    /** @return HasMany<StockReservation, $this> */
    public function activeReservations(): HasMany
    {
        return $this->hasMany(StockReservation::class)->whereNull('released_at');
    }

    public function availableQuantity(?int $excludingOrder = null): int
    {
        $reserved = $this->activeReservations()
            ->when($excludingOrder !== null, fn ($query) => $query->where('order_id', '!=', $excludingOrder))
            ->sum('quantity');

        return $this->quantity - (int) $reserved - LotLedger::expired($this->branch_id, $this->ingredient_id);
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
