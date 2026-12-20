<?php

namespace App\Http\Requests;

use App\Services\Cabinet\CabinetDataService;
use App\Support\Cabinet\CabinetTable;
use App\Support\Cabinet\FinanceType;
use Illuminate\Validation\Rule;

class FinanceIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        $seller = $this->user()?->ensureSeller();
        $accounts = $seller
            ? array_column(app(CabinetDataService::class)->accounts($seller), 'id')
            : [];

        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(FinanceType::values())],
            'store' => ['sometimes', 'nullable', 'string', Rule::in($accounts)],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['date', 'amount', 'type'])],
            'dir' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'search' => __('mypolka.fields.search'),
            'type' => __('mypolka.fields.type'),
            'store' => __('mypolka.fields.store'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
