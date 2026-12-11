<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['phone', 'email', 'name'] as $key) {
            $value = $this->input($key);
            if (is_string($value)) {
                $this->merge([$key => match ($key) {
                    'phone' => Phone::normalize($value),
                    'email' => mb_strtolower(trim($value)),
                    'name' => trim((string) preg_replace('/\s+/u', ' ', $value)),
                }]);
            }
        }
    }

    public function rules(): array
    {
        $id = $this->user()->id;

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{8,15}$/', Rule::unique('users', 'phone')->ignore($id)],
            'address' => ['nullable', 'string', 'max:500'],
            'email' => ['sometimes', 'required', 'string', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($id)],
            'current_password' => ['nullable', 'string', 'max:200'],
        ];
    }
}
