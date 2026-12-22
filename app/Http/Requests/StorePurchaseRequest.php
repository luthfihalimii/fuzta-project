<?php

namespace App\Http\Requests;

use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role(), [Role::Owner, Role::Cashier, Role::Kitchen], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = now('Asia/Jakarta');

        return [
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'supplier_id' => ['required', 'integer'], // exists di action → 404 sesuai spec
            'received_at' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today->toDateString(),
                'after_or_equal:'.$today->copy()->subDays(90)->toDateString()],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:100', 'not_regex:/^po:/i'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.ingredient_id' => ['required', 'integer', 'exists:ingredients,id'],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.batch_code' => ['nullable', 'string', 'max:80', 'required_with:items.*.expires_on'],
            'items.*.expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:received_at', 'required_with:items.*.batch_code'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_price' => ['required', 'integer', 'min:0'],
        ];
    }
}
