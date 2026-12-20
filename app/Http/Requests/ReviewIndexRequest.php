<?php

namespace App\Http\Requests;

use App\Support\Cabinet\CabinetTable;
use Illuminate\Validation\Rule;

class ReviewIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'rating' => ['sometimes', 'nullable', 'string', Rule::in(['1', '2', '3', '4', '5'])],
            'answered' => ['sometimes', 'nullable', 'string', Rule::in(['answered', 'unanswered'])],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['name', 'date', 'rating', 'status'])],
            'dir' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'search' => __('mypolka.fields.search'),
            'rating' => __('mypolka.fields.rating'),
            'answered' => __('mypolka.fields.response'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
