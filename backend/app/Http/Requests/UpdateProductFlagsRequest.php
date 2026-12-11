<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProductFlagsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.manage') ?? false;
    }

    public function rules(): array
    {
        return [
            'is_available' => ['required', 'boolean'],
            'is_featured' => ['required', 'boolean'],
        ];
    }
}
