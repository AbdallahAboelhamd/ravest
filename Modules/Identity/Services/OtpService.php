<?php

namespace Modules\Identity\Services;

use App\Models\OtpCode;
use App\Support\Settings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Mail\OtpCodeMail;

/**
 * OTP lifecycle: hashed storage, expiry/attempts from settings,
 * previous unconsumed codes invalidated on resend.
 */
class OtpService
{
    public const PURPOSES = ['register', 'reset_password', 'verify_email', 'login'];

    public function send(string $email, string $purpose, ?string $ip = null): void
    {
        // Invalidate outstanding codes for the same email+purpose.
        OtpCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')->update(['consumed_at' => now()]);

        $length = Settings::int('otp.length', 6);
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);

        OtpCode::create([
            'email' => $email,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(Settings::int('otp.ttl_minutes', 10)),
            'attempts' => 0,
            'ip' => $ip,
        ]);

        Mail::to($email)->send(new OtpCodeMail($code, $purpose));
    }

    /**
     * @throws ValidationException on invalid/expired/exhausted code.
     */
    public function verify(string $email, string $purpose, string $code, bool $consume = true): OtpCode
    {
        $otp = OtpCode::where('email', $email)->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->latest('id')->first();

        $maxAttempts = Settings::int('otp.max_attempts', 5);

        if (! $otp || $otp->isExpired() || $otp->attempts >= $maxAttempts) {
            throw ValidationException::withMessages([
                'otp_code' => [__('auth.otp_invalid')],
            ]);
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw ValidationException::withMessages([
                'otp_code' => [__('auth.otp_invalid')],
            ]);
        }

        if ($consume) {
            $otp->forceFill(['consumed_at' => now()])->save();
        }

        return $otp;
    }
}
