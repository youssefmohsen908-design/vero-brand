<?php

namespace App\Http\Requests;

use App\Support\PasswordRules;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', 'unique:users,phone'],
            'email' => ['required', 'string', 'email:rfc', 'max:190', 'unique:users,email'],
            'address' => ['required', 'string', 'max:500'],
            'password' => ['required', 'confirmed', PasswordRules::make()],
        ];
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        if (is_string($this->input('phone'))) {
            $merge['phone'] = Phone::normalize($this->input('phone'));
        }
        if (is_string($this->input('email'))) {
            $merge['email'] = mb_strtolower(trim($this->input('email')));
        }
        if (is_string($this->input('name'))) {
            $merge['name'] = trim((string) preg_replace('/\s+/u', ' ', $this->input('name')));
        }
        $this->merge($merge);
    }
}
