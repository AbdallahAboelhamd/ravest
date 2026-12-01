<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\Service;
use Modules\Catalog\Models\ServicePrice;

class StoreServicePriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $service = $this->route('service');
        $laundry = $service instanceof Service ? $service->laundry : Laundry::query()->find($this->input('laundry_id'));

        return $laundry !== null && ($this->user()?->can('manageServices', $laundry) ?? false);
    }

    public function rules(): array
    {
        return [
            'laundry_id' => ['required', 'integer', 'exists:laundries,id'],
            'garment_type_id' => ['nullable', 'integer', 'exists:garment_types,id'],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $service = $this->route('service');
            $laundryId = $this->integer('laundry_id');
            if ($validator->errors()->hasAny(['laundry_id', 'garment_type_id']) || ! $service instanceof Service) {
                return;
            }

            if ((int) $service->laundry_id !== $laundryId) {
                $validator->errors()->add('laundry_id', 'The laundry must own the selected service.');

                return;
            }

            if (($service->unit === 'kg' && $this->filled('garment_type_id')) || ($service->unit === 'piece' && ! $this->filled('garment_type_id'))) {
                $validator->errors()->add('garment_type_id', 'Garment type is required for piece services and omitted for kg services.');

                return;
            }

            $duplicate = ServicePrice::query()->where('service_id', $service->getKey());
            $this->filled('garment_type_id')
                ? $duplicate->where('garment_type_id', $this->integer('garment_type_id'))
                : $duplicate->whereNull('garment_type_id');

            if ($duplicate->exists()) {
                $validator->errors()->add('garment_type_id', 'A price already exists for this service and garment type.');
            }
        }];
    }
}
