<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLaundryStaffRequest extends FormRequest
{
    private const STAFF_PERMISSIONS = ['orders.manage', 'services.manage', 'reports.view', 'staff.manage', 'profile.edit'];

    public function authorize(): bool
    {
        $staff = $this->route('staff');

        // Staff may manage others but never edit their own record — otherwise
        // a staff.manage holder could grant themselves permissions=null (all).
        if ($staff !== null && (int) $staff->user_id === (int) $this->user()?->id) {
            return false;
        }

        return $this->user()?->can('manage', $staff) ?? false;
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
