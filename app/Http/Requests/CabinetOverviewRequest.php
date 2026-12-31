<?php

namespace App\Http\Requests;

use App\Support\Cabinet\CabinetPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CabinetOverviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'marketplace' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(config('marketplaces', []))),
            ],
            'period' => ['sometimes', 'nullable', 'string', Rule::in(CabinetPeriod::values())],
            'section' => ['sometimes', 'nullable', 'string', Rule::in(['core', 'widgets'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'marketplace' => __('mypolka.fields.marketplace'),
            'period' => __('mypolka.fields.period'),
        ];
    }
}
