<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Logistics\Enums\DriverVehicleType;

class DriverOnboardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('driver', 'web') ?? false;
    }

    public function rules(): array
    {
        return [
            'vehicle_type' => ['required', 'string', Rule::enum(DriverVehicleType::class)],
            'plate_number' => ['nullable', 'string', 'max:32'],
        ];
    }
}
