<?php

namespace Modules\Engagement\Services;

use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Modules\Engagement\Enums\ReferralStatus;
use Modules\Engagement\Models\Referral;
use Modules\Engagement\Models\ReferralCode;
use RuntimeException;

/**
 * Referral skeleton — DEFERRED per client. Schema + registration only:
 * code generation, one code per user, and the anti-abuse rules
 * (UNIQUE referred_user_id — one code ever per new customer; no
 * self-referral). Qualification (points after the referred user's first
 * completed + paid order) and the apply-points endpoint are post-MVP —
 * wired when the client lifts the deferral.
 */
class ReferralService
{
    /** One active code per user; regenerate keeps the same row. */
    public function ensureCodeFor(int $userId): ReferralCode
    {
        $existing = ReferralCode::query()->where('user_id', $userId)->first();
        if ($existing !== null) {
            return $existing;
        }

        return ReferralCode::query()->create([
            'user_id' => $userId,
            'code' => $this->uniqueCode(),
            'is_active' => true,
            'points_per_use' => Settings::int('referral.points_per_use'),
        ]);
    }

    /**
     * A new customer applies a referrer's code: creates the pending
     * referral. Each user can be referred once (DB unique).
     */
    public function applyCode(int $referredUserId, string $code): Referral
    {
        $referralCode = ReferralCode::query()
            ->where('code', strtoupper(trim($code)))
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->first();

        if ($referralCode === null) {
            throw new RuntimeException('Invalid or expired referral code.');
        }

        if ($referralCode->user_id === $referredUserId) {
            throw new RuntimeException('You cannot use your own referral code.');
        }

        try {
            return Referral::query()->create([
                'referrer_id' => $referralCode->user_id,
                'referred_user_id' => $referredUserId,
                'referral_code_id' => $referralCode->id,
                'status' => ReferralStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new RuntimeException('This account has already used a referral code.');
        }
    }

    private function uniqueCode(): string
    {
        do {
            $code = strtoupper(Str::random(8));
        } while (ReferralCode::query()->where('code', $code)->exists());

        return $code;
    }
}
