<?php

namespace App\Modules\Reporting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DashboardAiRequest extends FormRequest
{
    public function rules(): array
    {
        abort_unless(config('services.ai.enabled'), 404);

        return [
            'mode' => ['required', 'in:chat,forecast,sentiment'],
            'role' => ['missing'],
            'message' => ['required_unless:mode,forecast', 'prohibited_if:mode,forecast', 'string', 'max:2000'],
            'branch' => ['required_if:mode,forecast', 'prohibited_unless:mode,forecast', 'integer', 'exists:branches,id,is_active,1'],
        ];
    }
}
