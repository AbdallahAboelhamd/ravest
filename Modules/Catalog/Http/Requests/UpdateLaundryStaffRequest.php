<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLaundryStaffRequest extends FormRequest
{
    private const STAFF_PERMISSIONS = ['orders.manage', 'services.manage', 'reports.view', 'staff.manage', 'profile.edit'];

    public function authorize(): bool
    {
        return $this->user()?->can('manage', $this->route('staff')) ?? false;
    }

    public function rules(): array
    {
        return [
            'role' => ['sometimes', Rule::in(['manager', 'staff'])],
            'permissions' => ['sometimes', 'nullable', 'array'],
            'permissions.*' => ['string', Rule::in(self::STAFF_PERMISSIONS)],
        ];
    }
}
