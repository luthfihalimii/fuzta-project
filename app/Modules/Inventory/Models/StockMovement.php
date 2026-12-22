<?php

namespace App\Modules\Inventory\Models;

use App\Models\User;
use App\Modules\Branches\Models\Branch;
use App\Modules\Inventory\Actions\LotLedger;
use App\Modules\Inventory\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

#[Fillable([
    'branch_id',
    'ingredient_id',
    'unit_id',
    'quantity',
    'type',
    'reason',
    'reference_type',
    'reference_id',
    'actor_id',
    'batch_code',
    'expires_on',
])]
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'type' => StockMovementType::class,
            'reference_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::created(LotLedger::record(...));
        static::updating(function (): void {
            throw new LogicException('Stock movements are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new LogicException('Stock movements are append-only and cannot be deleted.');
        });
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

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
