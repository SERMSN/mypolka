<?php

namespace App\Http\Requests;

use App\Support\Cabinet\CabinetPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CabinetFilterRequest extends FormRequest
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

    public function period(): CabinetPeriod
    {
        return CabinetPeriod::fromValue($this->validated()['period'] ?? null);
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
     * @return array<string, string|null>
     */
    public function filterMeta(): array
    {
        $period = $this->period();
        $marketplace = $this->marketplace();
        [$from, $to] = $period->range();

        return [
            'period' => $period->value,
            'period_label' => $period->label(),
            'marketplace' => $marketplace,
            'marketplace_label' => $marketplace
                ? __(config('marketplaces.'.$marketplace.'.label'))
                : null,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'locale' => str_replace('_', '-', app()->getLocale()),
        ];
    }
}
