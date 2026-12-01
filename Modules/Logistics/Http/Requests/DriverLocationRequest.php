<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Logistics\Models\Driver;

class DriverLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Driver::query()->where('user_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return ['lat' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'], 'lng' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7']];
    }
}
