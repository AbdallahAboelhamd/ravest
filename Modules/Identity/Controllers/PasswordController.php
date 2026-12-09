<?php

namespace Modules\Identity\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Http\Requests\ForgotPasswordRequest;
use Modules\Identity\Http\Requests\ResetPasswordRequest;
use Modules\Identity\Http\Requests\VerifyOtpRequest;
use Modules\Identity\Services\OtpService;

class PasswordController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::where('email', strtolower($request->email))->first();

        if ($user) {
            $this->otp->send($user->email, 'reset_password', $request->ip());
        }

        // Same response whether or not the account exists.
        return response()->json([
            'data' => ['message' => __('auth.reset_link_sent')],
        ]);
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        $email = strtolower($request->email);

        // Consume the code on success and trade it for a short-lived reset
        // token — the OTP becomes single-use instead of staying valid for
        // repeated verify calls until expiry.
        $this->otp->verify($email, 'reset_password', $request->otp_code);

        $token = Str::random(64);
        Cache::put($this->resetTokenKey($token), $email, now()->addMinutes(10));

        return response()->json([
            'data' => [
                'reset_token' => $token,
                'message' => 'Verification code is valid.',
            ],
        ]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        // OTP verification/attempt-counting must commit on its own — inside
        // the transaction below a failed guess would roll back the attempt
        // increment and brute-force lockout would never engage.
        $email = $this->resolveResetEmail($request);

        DB::transaction(function () use ($request, $email): void {
            $user = User::where('email', $email)->firstOrFail();
            $user->update(['password' => $request->password]);

            // Revoke all existing tokens — password change invalidates sessions.
            $user->tokens()->delete();

            Audit::record('auth.password_reset', $user, null, ['email' => $user->email]);
        });

        return response()->json([
            'data' => ['message' => __('auth.password_reset_done')],
        ]);
    }

    /**
     * Reset accepts either a single-use reset_token (issued by verify) or
     * the legacy otp_code path used by the documented app contract.
     */
    private function resolveResetEmail(ResetPasswordRequest $request): string
    {
        $token = $request->input('reset_token');

        $requestEmail = strtolower((string) $request->input('email'));

        if (is_string($token) && $token !== '') {
            // pull() = get + forget: the token works exactly once.
            $email = Cache::pull($this->resetTokenKey($token));

            // The token is bound to the email it was issued for — a token
            // must never reset a different account.
            if (! is_string($email) || $email !== $requestEmail) {
                throw ValidationException::withMessages([
                    'reset_token' => [__('auth.otp_invalid')],
                ]);
            }

            return $email;
        }

        $this->otp->verify($requestEmail, 'reset_password', (string) $request->input('otp_code'));

        return $requestEmail;
    }

    private function resetTokenKey(string $token): string
    {
        return 'password-reset:'.hash('sha256', $token);
    }
}
