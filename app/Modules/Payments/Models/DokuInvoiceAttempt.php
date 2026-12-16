<?php

namespace App\Modules\Payments\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['order_id', 'invoice_number', 'request_id', 'succeeded_at'])]
class DokuInvoiceAttempt extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['succeeded_at' => 'immutable_datetime'];
    }
}
