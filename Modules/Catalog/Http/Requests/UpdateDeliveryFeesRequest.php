<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDeliveryFeesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('zone')) ?? false;
    }

    public function rules(): array
    {
        return [
            'pickup_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,2'],
            'delivery_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,2'],
        ];
    }
}
