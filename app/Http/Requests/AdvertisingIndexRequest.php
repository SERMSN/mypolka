<?php

namespace App\Http\Requests;

use App\Support\Cabinet\AdStatus;
use App\Support\Cabinet\AdType;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Validation\Rule;

class AdvertisingIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(AdStatus::values())],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(AdType::values())],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['name', 'status', 'spend', 'revenue', 'drr', 'ctr', 'cpc', 'orders'])],
            'dir' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'search' => __('mypolka.fields.search'),
            'status' => __('mypolka.fields.status'),
            'type' => __('mypolka.fields.type'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
