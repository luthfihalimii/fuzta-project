<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['payment_id', 'actor_id', 'amount', 'qris_amount', 'reference', 'reason', 'refunded_at', 'proof_path'])]
class Refund extends Model
{
    protected $hidden = ['proof_path'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'qris_amount' => 'integer',
            'refunded_at' => 'immutable_datetime',
        ];
    }
}
