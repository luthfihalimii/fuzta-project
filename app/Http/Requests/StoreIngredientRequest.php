<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreIngredientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'base_unit_id' => ['required', 'integer', 'exists:units,id'],
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
            'opening_quantity' => ['nullable', 'integer', 'min:1'],
            'opening_branch_id' => ['required_with:opening_quantity', 'nullable', 'integer', 'exists:branches,id'],
            'opening_reason' => ['required_with:opening_quantity', 'nullable', 'string', 'max:1000'],
        ];
    }
}
