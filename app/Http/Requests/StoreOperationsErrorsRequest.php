<?php

namespace App\Http\Requests;

use App\Support\Cabinet\CabinetTable;
use App\Support\Sync\SyncErrorCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationsErrorsRequest extends FormRequest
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
            'sort' => ['sometimes', 'string', Rule::in(['category', 'method', 'code', 'occurred'])],
            'dir' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
            'category' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_map(fn (SyncErrorCategory $category): string => $category->value, SyncErrorCategory::cases())),
            ],
            'type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(config('ozon.sync.types', []))),
            ],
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
            'search' => __('mypolka.fields.search'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
            'category' => __('mypolka.fields.category'),
            'type' => __('mypolka.fields.type'),
        ];
    }
}
