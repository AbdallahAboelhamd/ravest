<?php

namespace Modules\Identity\Services;

use App\Models\OtpCode;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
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

        // queue() keeps response timing uniform — a synchronous send leaks
        // whether the email exists via measurable latency (red-team L6).
        Mail::to($email)->queue(new OtpCodeMail($code, $purpose));
    }

    /**
     * @throws ValidationException on invalid/expired/exhausted code.
     */
    public function verify(string $email, string $purpose, string $code, bool $consume = true): OtpCode
    {
        // lockForUpdate inside a transaction: parallel guesses must not
        // race past the attempts cap (red-team L5 TOCTOU). The result is
        // returned — not thrown — so a wrong guess COMMITS its attempt
        // increment; throwing inside the transaction would roll it back
        // and silently disable brute-force lockout.
        $result = DB::transaction(function () use ($email, $purpose, $code, $consume): array {
            $otp = OtpCode::where('email', $email)->where('purpose', $purpose)
                ->whereNull('consumed_at')
                ->latest('id')->lockForUpdate()->first();

            $maxAttempts = Settings::int('otp.max_attempts', 5);

            if (! $otp || $otp->isExpired() || $otp->attempts >= $maxAttempts) {
                return ['valid' => false, 'otp' => null];
            }

            if (! Hash::check($code, $otp->code_hash)) {
                $otp->increment('attempts');

                return ['valid' => false, 'otp' => $otp];
            }

            if ($consume) {
                $otp->forceFill(['consumed_at' => now()])->save();
            }

            return ['valid' => true, 'otp' => $otp];
        });

        if (! $result['valid']) {
            throw ValidationException::withMessages([
                'otp_code' => [__('auth.otp_invalid')],
            ]);
        }

        return $result['otp'];
    }
}
