<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['payment_id', 'actor_id', 'amount', 'reference', 'reason', 'refunded_at'])]
class Refund extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'refunded_at' => 'immutable_datetime',
        ];
    }
}
