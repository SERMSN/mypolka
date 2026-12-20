<?php

namespace App\Http\Requests;

use App\Services\Cabinet\CabinetDataService;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Validation\Rule;

class StockIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        $seller = $this->user()?->ensureSeller();
        $warehouses = $seller
            ? array_keys(app(CabinetDataService::class)->warehouses($seller))
            : [];

        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'warehouse' => ['sometimes', 'nullable', 'string', Rule::in($warehouses)],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['name', 'available', 'avg_daily_sales', 'days_of_stock', 'in_transit'])],
            'dir' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'search' => __('mypolka.fields.search'),
            'warehouse' => __('mypolka.fields.warehouse'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
