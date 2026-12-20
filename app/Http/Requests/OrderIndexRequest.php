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
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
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

    public function marketplace(): ?string
    {
        $store = $this->user()?->activeStore();

        if ($store?->marketplace) {
            return $store->marketplace;
        }

        return $this->validated()['marketplace'] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'search' => __('mypolka.fields.search'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
            'status' => __('mypolka.fields.status'),
            'marketplace' => __('mypolka.fields.marketplace'),
            'period' => __('mypolka.fields.period'),
        ];
    }
}
