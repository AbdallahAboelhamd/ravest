<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Catalog\Models\LaundryStaff;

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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $input = $this->all();
            // In update, an absent permissions key means "leave unchanged" —
            // only an explicit value (including null = all) needs the check.
            if (! array_key_exists('permissions', $input)) {
                return;
            }

            /** @var LaundryStaff $staff */
            $staff = $this->route('staff');
            $laundry = $staff?->laundry;
            $isOwner = $laundry !== null && $laundry->owner_id === $this->user()?->id;

            // Admins with laundries.manage can manage staff as if they were owners.
            $isAdmin = $this->user()?->can('laundries.manage') ?? false;

            $actorStaff = $laundry?->staff()->where('user_id', $this->user()?->id)->first();
            $actorHasAll = $isOwner || $isAdmin || ($actorStaff !== null && $actorStaff->permissions === null);

            // Treat omission as null (= all permissions) for the ceiling check.
            $granted = $input['permissions'] ?? null;

            if ($granted === null) {
                if (! $actorHasAll) {
                    $validator->errors()->add('permissions',
                        'Only the owner or a full-permission staff member can grant all permissions.');
                }

                return;
            }

            if (! $actorHasAll && is_array($granted)) {
                $held = $actorStaff->permissions ?? [];
                if (array_diff($granted, $held) !== []) {
                    $validator->errors()->add('permissions',
                        'You cannot grant permissions you do not have.');
                }
            }
        });
    }
}
