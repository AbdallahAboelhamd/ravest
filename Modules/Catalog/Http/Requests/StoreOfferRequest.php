<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\Catalog\Models\Laundry;

class StoreOfferRequest extends FormRequest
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
            'discount_type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'code' => ['nullable', 'string', 'max:255', 'unique:offers,code'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_user_limit' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['discount_type', 'value', 'starts_at', 'ends_at'])) {
                return;
            }

            if ($this->input('discount_type') === 'percent' && bccomp((string) $this->input('value'), '100.00', 2) > 0) {
                $validator->errors()->add('value', 'Percentage discounts cannot exceed 100.00.');
            }

            if ($this->filled('starts_at') && $this->filled('ends_at') && strtotime($this->input('ends_at')) <= strtotime($this->input('starts_at'))) {
                $validator->errors()->add('ends_at', 'The end date must be after the start date.');
            }
        }];
    }
}
