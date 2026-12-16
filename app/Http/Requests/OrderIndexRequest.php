<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Support\Cabinet\CabinetPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderIndexRequest extends FormRequest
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
            'sort' => ['sometimes', 'string', Rule::in(['date', 'number', 'marketplace', 'total', 'status'])],
            'dir' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(Order::PER_PAGE_OPTIONS)],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(Order::STATUSES))],
            'marketplace' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(config('marketplaces', []))),
            ],
            'period' => ['sometimes', 'nullable', 'string', Rule::in(CabinetPeriod::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
            'status' => __('mypolka.fields.status'),
            'marketplace' => __('mypolka.fields.marketplace'),
            'period' => __('mypolka.fields.period'),
        ];
    }
}
