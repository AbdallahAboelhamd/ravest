<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Logistics\Enums\DriverVehicleType;

class UpdateDriverProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('driver', 'web') ?? false;
    }

    public function rules(): array
    {
        return [
            'vehicle_type' => ['sometimes', 'string', Rule::enum(DriverVehicleType::class)],
            'plate_number' => ['sometimes', 'nullable', 'string', 'max:32'],
        ];
    }
}
