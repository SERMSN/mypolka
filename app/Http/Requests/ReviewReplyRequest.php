<?php

namespace App\Http\Requests;

class ReviewReplyRequest extends CabinetFilterRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'answer' => ['required', 'string', 'max:1000'],
        ]);
    }

    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
            'answer' => __('mypolka.fields.answer'),
        ]);
    }
}
