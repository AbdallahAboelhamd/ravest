<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Laundry;
use Modules\Catalog\Models\LaundryStaff;
use Modules\Orders\Enums\OrderStatus;

class LaundryOrdersIndexRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $userId = $this->user()?->id;
        $ownsLaundry = Laundry::query()->where('owner_id', $userId)->exists();
        $staff = LaundryStaff::query()->where('user_id', $userId)->first();

        return $ownsLaundry || ($staff !== null && ($staff->permissions === null || in_array('orders.manage', $staff->permissions, true)));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::enum(OrderStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ];
    }
}
