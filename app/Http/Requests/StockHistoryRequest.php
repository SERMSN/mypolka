<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StockHistoryRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'warehouse' => ['sometimes', 'nullable', 'string', 'max:64'],
            'scheme' => ['sometimes', 'nullable', 'string', Rule::in(['fbo', 'fbs', 'rfbs', 'fbp'])],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'warehouse' => __('mypolka.fields.warehouse'),
        ]);
    }
}
