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
use Modules\Identity\Http\Requests\LoginRequest;
use Modules\Identity\Http\Requests\RegisterRequest;
use Modules\Identity\Http\Requests\UpdatePasswordRequest;
use Modules\Identity\Http\Requests\UpdateProfileRequest;
use Modules\Identity\Http\Resources\UserResource;
use Modules\Identity\Services\OtpService;

class AuthController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = DB::transaction(function () use ($request) {
            $this->otp->verify($request->email, 'register', $request->otp_code);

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
                'locale' => $request->locale ?? 'ar',
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
            $user->assignRole($request->validated('role'));
            $user->markEmailAsVerified();

            return $user;
        });

        Audit::record('auth.register', $user, null, ['email' => $user->email]);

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
        $request->user()->update(['password' => $request->validated('password')]);
        Audit::record('auth.password_updated', $request->user(), null);

        return response()->json(['data' => ['message' => 'Password updated.']]);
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
