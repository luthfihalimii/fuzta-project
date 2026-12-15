<?php

namespace App\Modules\Branches\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\ExcludeIf;

class SaveBranchScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('branch'));
    }

    /** @return array<string, list<string|ExcludeIf>> */
    public function rules(): array
    {
        $closed = $this->boolean('is_closed');

        return [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now('Asia/Jakarta')->toDateString()],
            'is_closed' => ['required', 'boolean'],
            'opens_at' => [Rule::excludeIf($closed), 'required', 'date_format:H:i'],
            'closes_at' => [Rule::excludeIf($closed), 'required', 'date_format:H:i', 'after:opens_at'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.after_or_equal' => 'Pilih hari ini atau tanggal setelahnya dalam WIB.',
            'closes_at.after' => 'Jam tutup harus setelah jam buka pada tanggal yang sama.',
        ];
    }
}
