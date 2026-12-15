<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Inventory\Models\Ingredient;
use App\Modules\Inventory\Models\Unit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['ingredient_id', 'unit_id', 'base_unit_id', 'quantity', 'base_quantity', 'unit_price', 'received_quantity'])]
class PurchaseOrderItem extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'base_quantity' => 'integer',
            'unit_price' => 'integer',
            'received_quantity' => 'integer',
        ];
    }

    /** @return BelongsTo<Ingredient, $this> */
    public function ingredient(): BelongsTo
    {
        return $this->belongsTo(Ingredient::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
