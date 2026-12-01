<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Logistics\Models\Driver;

class UpdateDriverAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Driver::query()->where('user_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return ['availability' => ['required', Rule::in(['online', 'offline'])]];
    }
}
