<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Logistics\Models\DriverAssignment;

class DriverDeliveryRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof DriverAssignment && $assignment->driver()->where('user_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return [
            'code' => ['nullable', 'digits:6', 'required_without:signature'],
            'signature' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'required_without:code'],
        ];
    }
}
