<?php

namespace App\Modules\Purchasing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceivePurchaseOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() === true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'received_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer', 'distinct'],
            'items.*.batch_code' => ['nullable', 'string', 'max:80', 'required_with:items.*.expires_on'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:received_at', 'required_with:items.*.batch_code'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }
}
