<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\PaymentMethod;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        // Only the methods the store has enabled in the admin panel are accepted.
        $methods = PaymentMethod::enabledCodes();

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+\-\s()]{6,30}$/'],
            'address' => ['required', 'string', 'max:500'],
            'payment_method' => ['required', Rule::in($methods)],
            'idempotency_key' => ['required', 'uuid'],
            'receipt' => [
                Rule::requiredIf(fn () => in_array($this->input('payment_method'), config('vero.receipt_required_methods'), true)),
                'nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:5120',
            ],
        ];
    }
}
