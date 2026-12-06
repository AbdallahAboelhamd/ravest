<?php

namespace Modules\Identity\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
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
        $verified = $request->otp_code !== null;

        if ($verified) {
            $this->otp->verify($request->email, 'register', $request->otp_code);
        }

        $user = DB::transaction(function () use ($request, $verified) {
            $name = $request->name ?? trim(trim((string) $request->first_name).' '.trim((string) $request->last_name));

            $user = User::create([
                'name' => $name,
                'email' => $request->email,
                'phone' => $request->phone,
                'gender' => $request->gender,
                // Password is set on a later screen in the app flow — a random
                // hash keeps the NOT NULL column while blocking password login
                // until the user sets one via PUT auth/password.
                'password' => $request->password !== null
                    ? $request->password
                    : Str::random(40),
                'password_set_at' => $request->password !== null ? now() : null,
                'locale' => $request->locale ?? 'ar',
                'status' => 'active',
                'email_verified_at' => $verified ? now() : null,
            ]);
            $user->assignRole($request->validated('role'));
            if ($verified) {
                $user->markEmailAsVerified();
            }

            return $user;
        });

        Audit::record('auth.register', $user, null, ['email' => $user->email]);

        if (! $verified) {
            // App flow verifies email on the last onboarding screen.
            $this->otp->send($user->email, 'register', $request->ip());
        }

        return $this->tokenResponse($user, 'Registration successful.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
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

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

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
        $old = $user->only(['name', 'phone', 'locale', 'avatar']);

        $user->update($request->validated());

        Audit::record('auth.profile_update', $user, $old, $user->only(array_keys($request->validated())));

        return response()->json(['data' => new UserResource($user->fresh())]);
    }

    private function tokenResponse(User $user, string $message, int $status = 200): JsonResponse
    {
        $token = $user->createToken('api')->plainTextToken;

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
