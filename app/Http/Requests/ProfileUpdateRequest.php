<?php

namespace App\Http\Requests;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => [
                'nullable',
                'string',
                'regex:/^\d{10,15}$/',
                'max:20',
                Rule::unique('users', 'phone')->ignore($this->user()?->id),
            ],
            'inn' => [
                'nullable',
                'string',
                'regex:/^(?:\d{10}|\d{12})$/',
                Rule::unique('users', 'inn')->ignore($this->user()?->id),
            ],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => PhoneNumber::normalize((string) $this->input('phone')),
            'inn' => preg_replace('/\s+/', '', (string) $this->input('inn')) ?: null,
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => __('mypolka.profile.phoneInvalid'),
            'phone.unique' => __('mypolka.auth.signup.phoneTaken'),
            'inn.regex' => __('mypolka.profile.innInvalid'),
            'inn.unique' => __('mypolka.auth.signup.innTaken'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('mypolka.fields.name'),
            'phone' => __('mypolka.profile.phone'),
            'inn' => __('mypolka.profile.inn'),
            'avatar' => __('mypolka.profile.avatar'),
        ];
    }
}
