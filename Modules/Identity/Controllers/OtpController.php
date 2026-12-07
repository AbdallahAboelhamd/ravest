<?php

namespace Modules\Identity\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Modules\Identity\Http\Requests\OtpSendRequest;
use Modules\Identity\Services\OtpService;

class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otp) {}

    public function send(OtpSendRequest $request): JsonResponse
    {
        $email = strtolower($request->email);
        $purpose = $request->purpose;

        // Don't leak whether the email is registered — but block 'register'
        // OTPs for emails that already have an account, and 'reset_password'
        // OTPs for emails that don't.
        $exists = User::where('email', $email)->exists();

        if (($purpose === 'register' && $exists) || ($purpose === 'reset_password' && ! $exists)) {
            return response()->json([
                'data' => ['message' => __('auth.otp_sent')],
            ]);
        }

        $this->otp->send($email, $purpose, $request->ip());

        return response()->json([
            'data' => ['message' => __('auth.otp_sent')],
        ]);
    }
}
