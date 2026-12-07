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

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $input = $this->all();

            $laundry = Laundry::query()->find($this->input('laundry_id'));
            $isOwner = $laundry !== null && $laundry->owner_id === $this->user()?->id;

            // Admins with laundries.manage can manage staff as if they were owners.
            $isAdmin = $this->user()?->can('laundries.manage') ?? false;

            // The actor's own staff row: permissions === null means "all".
            $actorStaff = $laundry?->staff()->where('user_id', $this->user()?->id)->first();
            $actorHasAll = $isOwner || $isAdmin || ($actorStaff !== null && $actorStaff->permissions === null);

            // Treat omission as null (= all permissions) for the ceiling check.
            $granted = $input['permissions'] ?? null;

            // Explicit null = "all permissions" — only a full-permission actor.
            if ($granted === null) {
                if (! $actorHasAll) {
                    $validator->errors()->add('permissions',
                        'Only the owner or a full-permission staff member can grant all permissions.');
                }

                return;
            }

            // You cannot grant permissions you do not hold yourself — this
            // blocks the alt-account escalation where staff.manage was used
            // to mint a second account with every permission.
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
