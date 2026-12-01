<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Catalog\Models\ServicePrice;

class UpdateServicePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('servicePrice')) ?? false;
    }

    public function rules(): array
    {
        return [
            'garment_type_id' => ['sometimes', 'nullable', 'integer', 'exists:garment_types,id'],
            'price' => ['sometimes', 'required', 'numeric', 'min:0', 'decimal:0,2'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $price = $this->route('servicePrice');
            if (! $price instanceof ServicePrice || $validator->errors()->has('garment_type_id')) {
                return;
            }

            $garmentTypeId = $this->exists('garment_type_id') ? $this->integer('garment_type_id') : $price->garment_type_id;
            if (($price->service?->unit === 'kg' && $this->filled('garment_type_id')) || ($price->service?->unit === 'piece' && $this->exists('garment_type_id') && ! $this->filled('garment_type_id'))) {
                $validator->errors()->add('garment_type_id', 'Garment type is required for piece services and omitted for kg services.');

                return;
            }

            $duplicate = ServicePrice::withTrashed()->where('service_id', $price->service_id)->where('id', '<>', $price->getKey());
            $garmentTypeId === null
                ? $duplicate->whereNull('garment_type_id')
                : $duplicate->where('garment_type_id', $garmentTypeId);

            if ($duplicate->exists()) {
                $validator->errors()->add('garment_type_id', 'A price already exists for this service and garment type.');
            }
        }];
    }
}
