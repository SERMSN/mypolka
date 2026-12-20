<?php

namespace App\Http\Requests;

use App\Support\Cabinet\ReportType;
use Illuminate\Validation\Rule;

class ReportExportRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'type' => ['required', 'string', Rule::in(ReportType::values())],
            'format' => ['required', 'string', Rule::in(['csv', 'xlsx'])],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'type' => __('mypolka.fields.report'),
            'format' => __('mypolka.fields.format'),
        ]);
    }

    public function reportType(): ReportType
    {
        return ReportType::from($this->validated('type'));
    }

    public function fileFormat(): string
    {
        return $this->validated('format');
    }
}
