<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Logistics\Models\DriverAssignment;

class DriverPickupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof DriverAssignment && $assignment->driver()->where('user_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return ['code' => ['required', 'digits:6']];
    }
}
