<?php

namespace App\Http\Requests;

use App\Models\SyncRun;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOperationsRunsRequest extends FormRequest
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
            'sort' => ['sometimes', 'string', Rule::in(['type', 'mode', 'status', 'records', 'finished'])],
            'dir' => ['sometimes', 'string', Rule::in(['asc', 'desc'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
            'type' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(array_keys(config('ozon.sync.types', []))),
            ],
            'status' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in([
                    SyncRun::STATUS_QUEUED,
                    SyncRun::STATUS_RUNNING,
                    SyncRun::STATUS_SUCCESS,
                    SyncRun::STATUS_PARTIAL,
                    SyncRun::STATUS_FAILED,
                ]),
            ],
            'mode' => [
                'sometimes',
                'nullable',
                'string',
                Rule::in(['manual', 'initial', 'incremental', 'reconciliation']),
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
            'type' => __('mypolka.fields.type'),
            'status' => __('mypolka.fields.status'),
            'mode' => __('mypolka.fields.mode'),
        ];
    }
}
