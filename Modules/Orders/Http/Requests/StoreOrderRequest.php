<?php

namespace Modules\Orders\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use Modules\Orders\Models\Order;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'laundry_id' => ['required', 'integer', 'exists:laundries,id'],
            'pickup_address_id' => ['required', 'integer', 'exists:addresses,id'],
            'delivery_address_id' => ['required', 'integer', 'different:pickup_address_id', 'exists:addresses,id'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'items.*.garment_type_id' => ['nullable', 'integer', 'exists:garment_types,id'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999'],
            'extras' => ['sometimes', 'array', 'max:50'],
            'extras.*.laundry_extra_id' => ['required', 'integer', 'distinct', 'exists:laundry_extras,id'],
            'extras.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'offer_code' => ['nullable', 'string', 'max:64'],
            'pickup_scheduled_at' => ['nullable', 'date', 'after:now'],
            'delivery_scheduled_at' => ['nullable', 'date', 'after:pickup_scheduled_at'],
            'is_urgent' => ['sometimes', 'boolean'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $key = $this->idempotencyKey();
            if ($key === null || mb_strlen($key) < 8 || mb_strlen($key) > 128) {
                $validator->errors()->add('idempotency_key', 'A valid Idempotency-Key between 8 and 128 characters is required.');
            }
        }];
    }

    public function idempotencyKey(): ?string
    {
        return $this->header('Idempotency-Key') ?: $this->input('idempotency_key');
    }
}
