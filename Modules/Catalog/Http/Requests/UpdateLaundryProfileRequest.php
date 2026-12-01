<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Catalog\Models\Laundry;

class UpdateLaundryProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $laundry = Laundry::query()->find($this->input('laundry_id'));

        return $laundry !== null && ($this->user()?->can('update', $laundry) ?? false);
    }

    public function rules(): array
    {
        return [
            'laundry_id' => ['required', 'integer', 'exists:laundries,id'],
            'name_ar' => ['sometimes', 'required', 'string', 'max:255'],
            'name_en' => ['sometimes', 'required', 'string', 'max:255'],
            'logo' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address_line' => ['sometimes', 'required', 'string', 'max:255'],
            'lat' => ['sometimes', 'required', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'required', 'numeric', 'between:-180,180'],
            'working_hours' => ['sometimes', 'nullable', 'array'],
            'is_open' => ['sometimes', 'boolean'],
        ];
    }
}
