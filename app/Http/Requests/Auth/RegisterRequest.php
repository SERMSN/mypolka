<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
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
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['required', 'string', 'regex:/^\d{10,15}$/', 'max:20', Rule::unique(User::class)],
            'inn' => ['required', 'string', 'regex:/^(?:\d{10}|\d{12})$/', 'max:12', Rule::unique(User::class)],
            'password' => ['required', 'confirmed', Password::min(8)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => Str::lower(trim((string) $this->input('email'))),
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
            'email.unique' => __('mypolka.auth.signup.emailTaken'),
            'phone.unique' => __('mypolka.auth.signup.phoneTaken'),
            'phone.regex' => __('mypolka.auth.signup.phoneInvalid'),
            'inn.unique' => __('mypolka.auth.signup.innTaken'),
            'inn.regex' => __('mypolka.auth.signup.innInvalid'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => __('mypolka.fields.email'),
            'phone' => __('mypolka.fields.phone'),
            'inn' => __('mypolka.fields.inn'),
            'password' => __('mypolka.fields.password'),
        ];
    }
}
