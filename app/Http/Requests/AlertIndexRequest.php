<?php

namespace App\Http\Requests;

use App\Support\Cabinet\AlertSeverity;
use App\Support\Cabinet\AlertType;
use App\Support\Cabinet\CabinetTable;
use Illuminate\Validation\Rule;

class AlertIndexRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'severity' => ['sometimes', 'nullable', 'string', Rule::in(AlertSeverity::values())],
            'type' => ['sometimes', 'nullable', 'string', Rule::in(AlertType::values())],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['open', 'resolved'])],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['title', 'severity', 'type', 'created_at', 'status'])],
            'dir' => ['sometimes', 'nullable', 'string', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', Rule::in(CabinetTable::PER_PAGE_OPTIONS)],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'search' => __('mypolka.fields.search'),
            'severity' => __('mypolka.fields.severity'),
            'type' => __('mypolka.fields.type'),
            'status' => __('mypolka.fields.status'),
            'sort' => __('mypolka.fields.sort'),
            'dir' => __('mypolka.fields.dir'),
            'page' => __('mypolka.fields.page'),
            'per_page' => __('mypolka.fields.per_page'),
        ]);
    }
}
