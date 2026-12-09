<?php

namespace Modules\Identity\Controllers;

use App\Models\PendingRegistration;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Http\Requests\ChangeEmailRequest;
use Modules\Identity\Http\Requests\ConfirmEmailChangeRequest;
use Modules\Identity\Http\Requests\ConfirmRegistrationRequest;
use Modules\Identity\Http\Requests\LoginRequest;
use Modules\Identity\Http\Requests\RegisterRequest;
use Modules\Identity\Http\Requests\UpdatePasswordRequest;
use Modules\Identity\Http\Requests\UpdateProfileRequest;
use Modules\Identity\Http\Requests\VerifyEmailRequest;
use Modules\Identity\Http\Resources\UserResource;
use Modules\Identity\Services\OtpService;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        // Deferred flow (app screens): the payload waits in
        // pending_registrations and an OTP is sent — NO users row and NO
        // Sanctum token exist until POST /auth/register/confirm proves the
        // email. This prevents email pre-hijacking and throwaway accounts.
        if ($request->otp_code === null) {
            return $this->beginRegistration($request);
        }

        // Inline-OTP clients prove the email up front, so the account can be
        // created verified in a single call.
        $this->otp->verify($request->email, 'register', $request->otp_code);

        $user = DB::transaction(function () use ($request) {
            $user = $this->createUser($request->safe()->only([
                'name', 'first_name', 'last_name', 'email', 'phone', 'gender', 'locale', 'role',
                'city', 'district', 'lat', 'lng',
            ]), $request->password);
            $user->markEmailAsVerified();

            return $user;
        });

        Audit::record('auth.register', $user, null, ['email' => $user->email]);

        return $this->tokenResponse($user, 'Registration successful.', 201);
    }

    public function confirmRegistration(ConfirmRegistrationRequest $request): JsonResponse
    {
        $pending = PendingRegistration::query()
            ->where('token_hash', hash('sha256', $request->validated('registration_token')))
            ->lockForUpdate()
            ->first();

        if ($pending === null || $pending->isConsumed() || $pending->isExpired()) {
            throw ValidationException::withMessages([
                'registration_token' => [__('auth.registration_expired')],
            ]);
        }

        // Verify BEFORE the transaction: a wrong guess must commit its
        // attempt increment — inside the transaction the throw would roll
        // it back and brute-force lockout would never engage. On success
        // the OTP is consumed; if user creation then fails the user simply
        // requests a fresh code.
        $this->otp->verify($pending->email, 'register', $request->validated('otp_code'));

        $user = DB::transaction(function () use ($pending) {
            if (User::where('email', $pending->email)->exists()) {
                throw ValidationException::withMessages([
                    'email' => [__('validation.unique', ['attribute' => 'email'])],
                ]);
            }

            $pending->forceFill(['consumed_at' => now()])->save();
            PendingRegistration::query()
                ->where('email', $pending->email)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            $payload = ['email' => $pending->email] + $pending->payload;
            $user = $this->createUser($payload, $payload['password_hash'] ?? null);
            $user->markEmailAsVerified();

            return $user;
        });

        Audit::record('auth.register', $user, null, ['email' => $user->email]);

        return $this->tokenResponse($user, 'Registration successful.', 201);
    }

    private function beginRegistration(RegisterRequest $request): JsonResponse
    {
        $email = strtolower($request->email);

        // A fresh attempt supersedes any earlier pending registration for
        // the same email — only the newest registration_token stays usable.
        PendingRegistration::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $token = Str::random(48);

        PendingRegistration::create([
            'token_hash' => hash('sha256', $token),
            'email' => $email,
            'payload' => [
                'name' => $request->name,
                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'phone' => $request->phone,
                'gender' => $request->gender,
                'locale' => $request->locale,
                'role' => $request->validated('role'),
                'city' => $request->city,
                'district' => $request->district,
                'lat' => $request->lat,
                'lng' => $request->lng,
                // Stored hashed — the plaintext password never touches the DB.
                'password_hash' => $request->password !== null ? Hash::make($request->password) : null,
            ],
            'expires_at' => now()->addMinutes(30),
        ]);

        // App flow verifies email on the last onboarding screen.
        $this->otp->send($email, 'register', $request->ip());

        return response()->json([
            'data' => [
                'registration_token' => $token,
                'message' => __('auth.otp_sent'),
            ],
        ], 201);
    }

    /** @param array<string, mixed> $data */
    private function createUser(array $data, ?string $passwordOrHash): User
    {
        $name = $data['name'] ?? trim(trim((string) ($data['first_name'] ?? '')).' '.trim((string) ($data['last_name'] ?? '')));

        $user = User::create([
            'name' => $name,
            'email' => $data['email'] ?? '',
            'phone' => $data['phone'] ?? null,
            'gender' => $data['gender'] ?? null,
            // A random hash keeps the NOT NULL column while blocking password
            // login until the user sets one via PUT auth/password.
            'password' => $passwordOrHash ?? Str::random(40),
            'password_set_at' => $passwordOrHash !== null ? now() : null,
            'locale' => $data['locale'] ?? 'ar',
            'city' => $data['city'] ?? null,
            'district' => $data['district'] ?? null,
            'lat' => $data['lat'] ?? null,
            'lng' => $data['lng'] ?? null,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $user->assignRole($data['role']);

        return $user;
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        // Always run a hash check — even for unknown emails — so response
        // timing doesn't reveal whether the account exists.
        $hash = $user?->password ?? '$2y$12$nRezVvnPXfiOHJdzGhU8.ON3qRsaCM0mRNGyoRpAxxvisENviuKc6';

        if (! $user || ! Hash::check($request->password, $hash)) {
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if ($user->status !== 'active') {
            throw ValidationException::withMessages([
                'email' => [__('auth.account_disabled')],
            ]);
        }

        return $this->tokenResponse($user, 'Login successful.');
    }

    public function refresh(Request $request): JsonResponse
    {
        // Rotate the token before it expires: the current one is revoked and
        // a fresh token is issued, so a stolen token has a shorter window.
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        return $this->tokenResponse($user->fresh(), 'Token refreshed.');
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        // If the client identifies its device, release the FCM registration so
        // another account on this device can register without hitting the
        // cross-account 409 guard.
        $deviceId = $request->input('device_id');
        if (is_string($deviceId) && $deviceId !== '') {
            $request->user()->devices()->where('device_id', $deviceId)->delete();
        }

        return response()->json(['data' => ['message' => 'Logged out.']]);
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        // First-time set (OTP-only registration) has no real password yet —
        // password_set_at is null. Afterwards the current password is required.
        if ($user->password_set_at !== null) {
            if ($request->validated('current_password') === null
                || ! Hash::check($request->validated('current_password'), $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => [__('auth.password')],
                ]);
            }
        }

        $user->update([
            'password' => $request->validated('password'),
            'password_set_at' => now(),
        ]);
        // Revoke every other session — the current token stays valid.
        // currentAccessToken() is a TransientToken under tests/actingAs.
        $current = $user->currentAccessToken();
        $user->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $current->id))
            ->delete();
        Audit::record('auth.password_updated', $user, null);

        return response()->json(['data' => ['message' => 'Password updated.']]);
    }

    public function verifyEmail(VerifyEmailRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['data' => ['message' => 'Email already verified.']]);
        }

        $this->otp->verify($user->email, 'register', $request->otp_code);
        $user->markEmailAsVerified();
        Audit::record('auth.email_verified', $user, null, ['email' => $user->email]);

        return response()->json(['data' => ['message' => 'Email verified.']]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new UserResource($request->user())]);
    }

    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $fields = ['name', 'phone', 'gender', 'locale', 'avatar', 'city', 'district', 'lat', 'lng'];
        $old = $user->only($fields);

        $user->update($request->safe()->only($fields));

        Audit::record('auth.profile_update', $user, $old, $user->only(array_keys($request->safe()->only($fields))));

        return response()->json(['data' => new UserResource($user->fresh())]);
    }

    /**
     * Self-service email change: prove ownership of the NEW mailbox via OTP
     * before the address moves. The pending address lives in cache for 10
     * minutes; nothing changes until confirmEmailChange verifies the code.
     */
    public function requestEmailChange(ChangeEmailRequest $request): JsonResponse
    {
        $email = strtolower($request->validated('email'));

        Cache::put("email_change_pending:{$request->user()->id}", $email, now()->addMinutes(10));
        $this->otp->send($email, 'email_change', $request->ip());

        return response()->json(['data' => ['message' => 'Verification code sent to the new email address.']]);
    }

    public function confirmEmailChange(ConfirmEmailChangeRequest $request): JsonResponse
    {
        $user = $request->user();
        $pending = Cache::pull("email_change_pending:{$user->id}");

        abort_unless(is_string($pending), 422, 'No pending email change — request a new code first.');

        $this->otp->verify($pending, 'email_change', $request->validated('otp_code'));

        $old = ['email' => $user->email];
        $user->email = $pending;
        $user->email_verified_at = now();
        $user->save();

        Audit::record('auth.email_changed', $user, $old, ['email' => $pending]);

        return response()->json(['data' => new UserResource($user->fresh())]);
    }

    private function tokenResponse(User $user, string $message, int $status = 200): JsonResponse
    {
        // Admin sessions get a much shorter lifetime than customer/driver
        // tokens — a stolen admin token is only useful for hours, not months.
        $expiresAt = $user->hasAnyRole(['admin', 'admin_staff'])
            ? now()->addMinutes((int) config('sanctum.admin_expiration', 1440))
            : null;

        $token = $user->createToken('api', ['*'], $expiresAt)->plainTextToken;

        return response()->json([
            'data' => [
                'user' => new UserResource($user->load('roles')),
                'token' => $token,
                'token_type' => 'Bearer',
                'message' => $message,
            ],
        ], $status);
    }
}
