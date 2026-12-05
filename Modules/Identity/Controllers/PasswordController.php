<?php

namespace Modules\Identity\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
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
        $this->otp->verify(strtolower($request->email), 'reset_password', $request->otp_code, consume: false);

        return response()->json(['data' => ['message' => 'Verification code is valid.']]);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $email = strtolower($request->email);

        DB::transaction(function () use ($request, $email) {
            $this->otp->verify($email, 'reset_password', $request->otp_code);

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
}
