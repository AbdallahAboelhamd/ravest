<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\UpdateUserRequest;
use Modules\Admin\Http\Requests\UpdateUserStatusRequest;
use Modules\Admin\Http\Resources\AdminUserResource;

class UserAdminController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return AdminUserResource::collection(
            User::query()
                ->orderByDesc('id')
                ->paginate(30)
        );
    }

    public function show(User $user): AdminUserResource
    {
        return new AdminUserResource($user);
    }

    public function update(UpdateUserRequest $request, User $user): AdminUserResource
    {
        $old = $user->only(['name', 'phone', 'locale']);

        $user->fill($request->validated());
        $user->save();

        Audit::record('user.updated', $user, $old, $user->only(['name', 'phone', 'locale']));

        return new AdminUserResource($user);
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user): AdminUserResource
    {
        $old = ['status' => $user->status];

        $user->status = $request->validated('status');
        $user->save();

        Audit::record('user.status_changed', $user, $old, ['status' => $user->status]);

        return new AdminUserResource($user);
    }

    /** Soft-delete — the user keeps history (ratings, complaints, ledgers). */
    public function destroy(User $user): JsonResponse
    {
        abort_if((int) $user->id === (int) auth()->id(), 422, 'You cannot delete your own account.');

        $old = $user->only(['name', 'email', 'status']);
        $user->delete();

        Audit::record('user.deleted', $user, $old, null);

        return response()->json(null, 204);
    }
}
