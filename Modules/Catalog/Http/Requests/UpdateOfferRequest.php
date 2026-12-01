<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('offer')) ?? false;
    }

    public function rules(): array
    {
        $offer = $this->route('offer');

        return [
            'name_ar' => ['sometimes', 'required', 'string', 'max:255'],
            'name_en' => ['sometimes', 'required', 'string', 'max:255'],
            'discount_type' => ['sometimes', 'required', Rule::in(['percent', 'fixed'])],
            'value' => ['sometimes', 'required', 'numeric', 'gt:0', 'decimal:0,2'],
            'code' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('offers', 'code')->ignore($offer)],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date'],
            'usage_limit' => ['sometimes', 'nullable', 'integer', 'min:1'],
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

            $offer = $this->route('offer');
            $discountType = $this->input('discount_type', $offer->discount_type);
            $value = (string) $this->input('value', $offer->value);
            if ($discountType === 'percent' && bccomp($value, '100.00', 2) > 0) {
                $validator->errors()->add('value', 'Percentage discounts cannot exceed 100.00.');
            }

            $startsAt = $this->input('starts_at', $offer->starts_at?->toIso8601String());
            $endsAt = $this->input('ends_at', $offer->ends_at?->toIso8601String());
            if ($startsAt && $endsAt && strtotime($endsAt) <= strtotime($startsAt)) {
                $validator->errors()->add('ends_at', 'The end date must be after the start date.');
            }
        }];
    }
}
