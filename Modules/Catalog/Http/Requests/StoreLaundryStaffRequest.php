<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\Laundry;

class StoreLaundryStaffRequest extends FormRequest
{
    private const STAFF_PERMISSIONS = ['orders.manage', 'services.manage', 'reports.view', 'staff.manage', 'profile.edit'];

    public function authorize(): bool
    {
        $laundry = Laundry::query()->find($this->input('laundry_id'));

        return $laundry !== null && ($this->user()?->can('manageStaff', $laundry) ?? false);
    }

    public function rules(): array
    {
        return [
            'laundry_id' => ['required', 'integer', 'exists:laundries,id'],
            'user_id' => ['required', 'integer', 'exists:users,id', Rule::unique('laundry_staff')->where('laundry_id', $this->input('laundry_id'))->whereNull('deleted_at')],
            'role' => ['sometimes', Rule::in(['manager', 'staff'])],
            'permissions' => ['sometimes', 'nullable', 'array'],
            'permissions.*' => ['string', Rule::in(self::STAFF_PERMISSIONS)],
        ];
    }
}
