<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Logistics\Models\DriverAssignment;

class DriverPickupHandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof DriverAssignment && $assignment->driver()->where('user_id', $this->user()?->id)->exists();
    }

    public function rules(): array
    {
        return [
            'pieces_count' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'weight_kg' => ['nullable', 'numeric', 'min:0', 'decimal:0,3'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'condition_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
