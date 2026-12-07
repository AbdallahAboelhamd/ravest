<?php

namespace Modules\Catalog\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Modules\Catalog\Http\Requests\ManageStaffScopeRequest;
use Modules\Catalog\Http\Requests\StoreLaundryStaffRequest;
use Modules\Catalog\Http\Requests\UpdateLaundryStaffRequest;
use Modules\Catalog\Http\Resources\LaundryStaffResource;
use Modules\Catalog\Models\LaundryStaff;

class LaundryStaffController extends Controller
{
    public function index(ManageStaffScopeRequest $request): AnonymousResourceCollection
    {
        return LaundryStaffResource::collection(
            LaundryStaff::query()->where('laundry_id', $request->integer('laundry_id'))->with('user:id,name,avatar')->orderBy('id')->paginate(50),
        );
    }

    public function store(StoreLaundryStaffRequest $request): LaundryStaffResource
    {
        $data = $request->validated();
        $user = User::query()->findOrFail($data['user_id']);
        if (! $user->hasRole(UserRole::Laundry->value, 'web')) {
            abort(422, 'The selected user is not a laundry staff member.');
        }

        $staff = DB::transaction(function () use ($data): LaundryStaff {
            $staff = LaundryStaff::withTrashed()->where('laundry_id', $data['laundry_id'])->where('user_id', $data['user_id'])->first();
            if ($staff?->trashed()) {
                // On restore, explicitly set permissions to avoid inheriting an old
                // 'null' (= all) value that bypasses the ceiling check.
                $data['permissions'] = $data['permissions'] ?? [];
                $staff->restore();
                $staff->update($data);
            } else {
                $staff = LaundryStaff::query()->create($data);
            }
            Audit::record('laundry_staff.created', $staff, null, $staff->only(['laundry_id', 'user_id', 'role', 'permissions']));

            return $staff;
        });

        return new LaundryStaffResource($staff->load('user:id,name,avatar'));
    }

    public function update(UpdateLaundryStaffRequest $request, LaundryStaff $staff): LaundryStaffResource
    {
        $data = $request->validated();
        $old = $staff->only(array_keys($data));
        $staff->update($data);
        Audit::record('laundry_staff.updated', $staff, $old, $staff->only(array_keys($data)));

        return new LaundryStaffResource($staff->refresh()->load('user:id,name,avatar'));
    }

    public function destroy(LaundryStaff $staff): Response
    {
        $this->authorize('manage', $staff);
        $staff->delete();
        Audit::record('laundry_staff.deleted', $staff, ['deleted_at' => null], ['deleted_at' => $staff->deleted_at?->toIso8601String()]);

        return response()->noContent();
    }
}
