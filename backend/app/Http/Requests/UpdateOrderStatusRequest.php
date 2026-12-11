<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('orders.update') ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(array_keys(config('vero.order_transitions')))],
            'payment_status' => ['nullable', Rule::in(['awaiting_review', 'paid', 'rejected'])],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
