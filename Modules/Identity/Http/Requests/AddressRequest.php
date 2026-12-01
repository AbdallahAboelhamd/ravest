<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $required = $this->isMethod('patch') ? 'sometimes' : 'required';

        return [
            'label' => [$required, 'string', 'in:home,work,other'],
            'line1' => [$required, 'string', 'max:255'],
            'line2' => ['nullable', 'string', 'max:255'],
            'city' => [$required, 'string', 'max:100'],
            'district' => [$required, 'string', 'max:100'],
            'lat' => [$required, 'numeric', 'between:-90,90'],
            'lng' => [$required, 'numeric', 'between:-180,180'],
            'is_default' => ['nullable', 'boolean'],
            'service_zone_id' => ['nullable', 'integer', 'exists:service_zones,id'],
        ];
    }
}
