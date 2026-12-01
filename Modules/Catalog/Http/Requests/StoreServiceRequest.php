<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Laundry;

class StoreServiceRequest extends FormRequest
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
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'name_ar' => ['required', 'string', 'max:255'],
            'name_en' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::in(['piece', 'kg', 'order'])],
            'min_order_amount' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
