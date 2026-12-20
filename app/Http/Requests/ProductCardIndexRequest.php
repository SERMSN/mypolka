<?php

namespace App\Http\Requests;

use App\Support\Cabinet\CabinetTable;
use App\Support\Cabinet\CardCheck;
use App\Support\Cabinet\CardQualityStatus;
use Illuminate\Validation\Rule;

class ProductCardIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(CardQualityStatus::values())],
            'missing' => ['sometimes', 'nullable', 'string', Rule::in(CardCheck::values())],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['name', 'completeness', 'rating', 'issues'])],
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
            'missing' => __('mypolka.fields.missing'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
