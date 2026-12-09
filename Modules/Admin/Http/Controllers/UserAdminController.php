<?php

namespace Modules\Admin\Http\Controllers;

use App\Models\OtpCode;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Http\Requests\AdminReasonRequest;
use Modules\Admin\Http\Requests\ChangeUserEmailRequest;
use Modules\Admin\Http\Requests\ForceLogoutRequest;
use Modules\Admin\Http\Requests\UpdateUserRequest;
use Modules\Admin\Http\Requests\UpdateUserStatusRequest;
use Modules\Admin\Http\Resources\AdminUserResource;
use Modules\Catalog\Models\Laundry;
use Modules\Identity\Services\OtpService;
use Modules\Logistics\Models\Driver;
use Modules\Logistics\Models\DriverAssignment;
use Modules\Logistics\Models\DriverDocument;
use Modules\Logistics\Models\DriverJobOffer;
use Modules\Logistics\Models\DriverLocation;
use Modules\Orders\Models\Order;

class UserAdminController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return AdminUserResource::collection(
            User::query()
                ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
                ->when($request->query('role'), fn ($q, $role) => $q->whereHas('roles', fn ($r) => $r->where('name', $role)))
                ->when($request->query('city'), fn ($q, $city) => $q->where('city', $city))
                ->when($request->query('district'), fn ($q, $district) => $q->where('district', $district))
                ->when($request->query('q'), fn ($q, $term) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")))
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
        // Nobody suspends themselves, and only a full admin can suspend an
        // admin account — otherwise admin_staff could lock out the whole panel.
        abort_if($user->id === $request->user()->id, 403, 'You cannot change your own status.');
        abort_if($user->hasAnyRole(['admin', 'admin_staff'])
            && ! $request->user()->hasRole('admin'), 403, 'Only an admin can suspend an admin account.');

        $old = ['status' => $user->status];

        $user->status = $request->validated('status');
        $user->save();

        Audit::record('user.status_changed', $user, $old,
            ['status' => $user->status, 'reason' => $request->validated('reason')]);

        return new AdminUserResource($user);
    }

    /**
     * Force logout: revoke every API token and remove registered devices
     * (kills sessions AND push notifications). Reason is mandatory.
     */
    public function forceLogout(ForceLogoutRequest $request, User $user): JsonResponse
    {
        $old = [
            'tokens' => $user->tokens()->count(),
            'devices' => $user->devices()->count(),
        ];

        $user->tokens()->delete();
        $user->devices()->delete();

        Audit::record('user.force_logged_out', $user, $old,
            ['reason' => $request->validated('reason')]);

        return response()->json([
            'data' => [
                'revoked_tokens' => $old['tokens'],
                'removed_devices' => $old['devices'],
            ],
        ]);
    }

    /**
     * OTP unlock: consume every outstanding code for the user's email so a
     * fresh code can be requested — clears stuck/abused pending codes.
     */
    public function unlockOtp(AdminReasonRequest $request, User $user): JsonResponse
    {
        $consumed = OtpCode::where('email', $user->email)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        Audit::record('user.otp_unlocked', $user, null,
            ['reason' => $request->validated('reason'), 'consumed_codes' => $consumed]);

        return response()->json(['data' => ['consumed_codes' => $consumed]]);
    }

    /**
     * Trigger a password-reset OTP to the user's own email — the admin never
     * sees or sets the password; the user completes /auth/password/reset.
     */
    public function sendPasswordReset(AdminReasonRequest $request, User $user, OtpService $otp): JsonResponse
    {
        abort_unless($user->status === 'active', 422, 'Only active accounts can receive a password reset.');

        $otp->send($user->email, 'reset_password', $request->ip());

        Audit::record('user.password_reset_sent', $user, null,
            ['reason' => $request->validated('reason')]);

        return response()->json(['data' => ['message' => 'Password reset code sent to the user\'s email.']]);
    }

    /**
     * Change a user's email after manual identity verification. Marks the new
     * address verified (admin attested identity) and audits old → new.
     */
    public function changeEmail(ChangeUserEmailRequest $request, User $user): AdminUserResource
    {
        $old = ['email' => $user->email];
        $email = strtolower($request->validated('email'));

        $user->email = $email;
        $user->email_verified_at = now();
        $user->save();

        Audit::record('user.email_changed', $user, $old,
            ['email' => $email, 'reason' => $request->validated('reason')]);

        return new AdminUserResource($user);
    }

    /** Soft-delete — the user keeps history (ratings, complaints, ledgers). */
    public function destroy(User $user, Request $request): JsonResponse
    {
        abort_if((int) $user->id === (int) auth()->id(), 422, 'You cannot delete your own account.');

        if ($request->boolean('permanent')) {
            return $this->destroyPermanently($user);
        }

        $old = $user->only(['name', 'email', 'status']);
        $user->delete();

        Audit::record('user.deleted', $user, $old, null);

        return response()->json(null, 204);
    }

    /**
     * Hard delete — frozen accounts only, and only when there is no business
     * history (orders, driver assignments, owned laundry) that must be kept
     * for audit/financial records.
     */
    private function destroyPermanently(User $user): JsonResponse
    {
        abort_unless($user->status === 'suspended', 422, 'Suspend the account before permanently deleting it.');
        abort_if(Order::query()->where('customer_id', $user->id)->exists()
            || DriverAssignment::query()->whereHas('driver', fn ($q) => $q->where('user_id', $user->id))->exists()
            || Laundry::query()->where('owner_id', $user->id)->exists(),
            422, 'Account has business records (orders/assignments/laundry) — it cannot be permanently deleted.');

        DB::transaction(function () use ($user): void {
            $driver = Driver::query()->where('user_id', $user->id)->first();
            if ($driver !== null) {
                DriverLocation::query()->where('driver_id', $driver->id)->delete();
                DriverJobOffer::query()->where('driver_id', $driver->id)->delete();
                DriverDocument::query()->where('driver_id', $driver->id)->delete();
                $driver->forceDelete();
            }

            // Nullable actor references pointing at this user — null them out
            // so the hard delete is not blocked (audit trail keeps the row).
            DB::table('order_status_history')->where('actor_user_id', $user->id)->update(['actor_user_id' => null]);
            DB::table('driver_documents')->where('reviewed_by', $user->id)->update(['reviewed_by' => null]);

            // Referrals reference users via referrer_id/referred_user_id;
            // ratings via rater_id.
            DB::table('referrals')->where('referrer_id', $user->id)->orWhere('referred_user_id', $user->id)->delete();
            DB::table('ratings')->where('rater_id', $user->id)->delete();
            DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $user->id)->delete();

            foreach ([
                'devices', 'addresses', 'favorites', 'notifications', 'policy_acceptances',
                'laundry_staff', 'support_tickets', 'complaints', 'referral_codes',
                'point_transactions', 'offer_redemptions',
            ] as $table) {
                DB::table($table)->where('user_id', $user->id)->delete();
            }

            Audit::record('user.permanently_deleted', $user, ['status' => 'suspended'], null);
            $user->forceDelete();
        });

        return response()->json(null, 204);
    }
}
