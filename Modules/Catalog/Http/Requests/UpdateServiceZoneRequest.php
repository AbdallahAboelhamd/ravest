<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('zone')) ?? false;
    }

    public function rules(): array
    {
        return [
            'city' => ['sometimes', 'required', 'string', 'max:255'],
            'district' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('service_zones')->where('city', $this->input('city', $this->route('zone')->city))->ignore($this->route('zone'))],
            'center_lat' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'center_lng' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'required', 'numeric', 'gt:0', 'decimal:0,2'],
            'pickup_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,2'],
            'delivery_fee' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,2'],
            'polygon' => ['sometimes', 'nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
