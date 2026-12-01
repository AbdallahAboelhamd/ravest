<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\ServiceZone;

class StoreServiceZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceZone::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'city' => ['required', 'string', 'max:255'],
            'district' => ['required', 'string', 'max:255', Rule::unique('service_zones')->where('city', $this->input('city'))],
            'center_lat' => ['required', 'numeric', 'between:-90,90'],
            'center_lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'pickup_fee' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2'],
            'delivery_fee' => ['sometimes', 'numeric', 'min:0', 'decimal:0,2'],
            'polygon' => ['sometimes', 'nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
