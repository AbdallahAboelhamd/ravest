<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Laundry;

class StoreLaundryExtraRequest extends FormRequest
{
    public function authorize(): bool
    {
        $laundry = Laundry::query()->find($this->input('laundry_id'));

        return $laundry !== null && ($this->user()?->can('manageServices', $laundry) ?? false);
    }

    public function rules(): array
    {
        return [
            'laundry_id' => ['required', 'integer', 'exists:laundries,id'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'pricing_unit' => ['required', Rule::in(['per_order', 'per_piece'])],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
