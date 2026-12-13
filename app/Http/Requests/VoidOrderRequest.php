<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class VoidOrderRequest extends OrderReasonRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'stock_disposition' => ['nullable', Rule::in(['keep_consumed', 'return_stock'])],
            'stock_reason' => ['nullable', 'required_if:stock_disposition,return_stock', 'string', 'max:350'],
        ];
    }
}
