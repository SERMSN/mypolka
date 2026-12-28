<?php

namespace App\Http\Requests;

use App\Models\Seller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $store = $this->route('store');
        $identityLocked = $store instanceof Seller && filled($store->marketplace);

        return [
            'store_name' => $identityLocked
                ? ['sometimes', 'nullable', 'string', 'max:255']
                : ['required', 'string', 'max:255'],
            'marketplace' => [
                $identityLocked ? 'sometimes' : 'required',
                'string',
                Rule::in(array_keys(config('marketplaces', []))),
            ],
            'api_key' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'client_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'performance_client_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'performance_client_secret' => ['sometimes', 'nullable', 'string', 'max:4096'],
            'monthly_goal' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_name' => __('mypolka.fields.store_name'),
            'marketplace' => __('mypolka.fields.marketplace'),
            'api_key' => __('mypolka.fields.api_key'),
            'client_id' => __('mypolka.fields.client_id'),
            'performance_client_id' => __('mypolka.fields.performance_client_id'),
            'performance_client_secret' => __('mypolka.fields.performance_client_secret'),
            'monthly_goal' => __('mypolka.fields.monthly_goal'),
        ];
    }
}
