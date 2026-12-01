<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // Bounds/type checks run against SettingsRegistry in the controller —
        // the registry is the single source of truth per setting key.
        return [
            'value' => ['present'],
        ];
    }
}
