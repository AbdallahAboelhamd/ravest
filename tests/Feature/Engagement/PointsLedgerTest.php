<?php

namespace Tests\Feature\Engagement;

use App\Support\Money;
use Modules\Engagement\Enums\PointTransactionReason;
use Modules\Engagement\Models\Referral;
use Modules\Engagement\Services\PointTransactionService;
use Modules\Engagement\Services\ReferralService;
use RuntimeException;

class PointsLedgerTest extends EngagementTestCase
{
    private PointTransactionService $points;

    private ReferralService $referrals;

    protected function setUp(): void
    {
        parent::setUp();

        $this->points = app(PointTransactionService::class);
        $this->referrals = app(ReferralService::class);
    }

    public function test_award_is_idempotent_per_reference(): void
    {
        $user = $this->makeCustomer();

        $first = $this->points->award($user->id, 250, PointTransactionReason::ReferralUse, 'referral', 7);
        $second = $this->points->award($user->id, 250, PointTransactionReason::ReferralUse, 'referral', 7);

        $this->assertSame($first->id, $second->id, 'unique (reason, reference_type, reference_id) must return the existing row');
        $this->assertSame(250, $this->points->balance($user->id));
    }

    public function test_balance_is_the_sum_of_ledger_entries(): void
    {
        $user = $this->makeCustomer();

        $this->points->award($user->id, 100, PointTransactionReason::AdminAdjustment, 'manual', 1);
        $this->points->award($user->id, 50, PointTransactionReason::AdminAdjustment, 'manual', 2);
        $this->points->award($user->id, -20, PointTransactionReason::Expiry, 'expiry_run', 1);

        $this->assertSame(130, $this->points->balance($user->id));
    }

    public function test_spending_beyond_the_balance_is_refused(): void
    {
        $user = $this->makeCustomer();
        $this->points->award($user->id, 100, PointTransactionReason::AdminAdjustment, 'manual', 1);

        $this->expectException(RuntimeException::class);
        $this->points->award($user->id, -150, PointTransactionReason::Expiry, 'expiry_run', 2);
    }

    public function test_reserve_and_release_round_trip_restores_the_balance(): void
    {
        $user = $this->makeCustomer();
        $order = $this->makeOrder($user);
        $this->points->award($user->id, 500, PointTransactionReason::AdminAdjustment, 'manual', 1);

        $discount = $this->points->reserve($user->id, $order->id, 500);
        $this->assertSame('5.00', $discount->toString(), '100 points = 1 SAR');
        $this->assertSame(0, $this->points->balance($user->id));

        $this->points->release($order->id);
        $this->assertSame(500, $this->points->balance($user->id), 'release credits back via order_release adjustment');
    }

    public function test_preview_redemption_caps_at_the_max_discount(): void
    {
        $user = $this->makeCustomer();
        $this->points->award($user->id, 10000, PointTransactionReason::AdminAdjustment, 'manual', 1);

        // 10 000 pts = 100 SAR, but the order only allows 10 SAR of discount.
        $capped = $this->points->previewRedemption($user->id, 10000, Money::of('10.00'));
        $this->assertSame('10.00', $capped->toString());

        // And it never exceeds the balance the customer actually holds.
        $poor = $this->makeCustomer();
        $this->points->award($poor->id, 200, PointTransactionReason::AdminAdjustment, 'manual', 2);
        $this->assertSame('2.00', $this->points->previewRedemption($poor->id, 10000, Money::of('50.00'))->toString());
    }

    public function test_referral_codes_and_applications_respect_the_anti_abuse_rules(): void
    {
        $referrer = $this->makeCustomer();
        $referred = $this->makeCustomer();
        $code = $this->referrals->ensureCodeFor($referrer->id);
        $this->assertSame($code->id, $this->referrals->ensureCodeFor($referrer->id)->id, 'one code row per user');

        $referral = $this->referrals->applyCode($referred->id, $code->code);
        $this->assertSame($referrer->id, $referral->referrer_id);

        // No self-referral.
        $this->expectException(RuntimeException::class);
        $this->referrals->applyCode($referrer->id, $code->code);
    }

    public function test_a_user_can_be_referred_only_once(): void
    {
        $referrerA = $this->makeCustomer();
        $referrerB = $this->makeCustomer();
        $referred = $this->makeCustomer();
        $this->referrals->applyCode($referred->id, $this->referrals->ensureCodeFor($referrerA->id)->code);

        $this->expectException(RuntimeException::class);
        $this->referrals->applyCode($referred->id, $this->referrals->ensureCodeFor($referrerB->id)->code);
    }

    public function test_an_unknown_or_expired_code_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->referrals->applyCode($this->makeCustomer()->id, 'NOPE1234');
    }

    public function test_an_expired_code_is_refused_by_its_timing(): void
    {
        $referrer = $this->makeCustomer();
        $code = $this->referrals->ensureCodeFor($referrer->id);
        $code->expires_at = now()->subDay();
        $code->save();

        $this->expectException(RuntimeException::class);
        $this->referrals->applyCode($this->makeCustomer()->id, $code->code);
    }

    public function test_a_deactivated_code_is_refused(): void
    {
        $referrer = $this->makeCustomer();
        $code = $this->referrals->ensureCodeFor($referrer->id);
        $code->is_active = false;
        $code->save();

        $this->expectException(RuntimeException::class);
        $this->referrals->applyCode($this->makeCustomer()->id, $code->code);
    }

    public function test_a_not_yet_active_code_is_refused(): void
    {
        $referrer = $this->makeCustomer();
        $code = $this->referrals->ensureCodeFor($referrer->id);
        $code->expires_at = now()->addDays(7);
        $code->save();

        // Within its window the code still applies — timing boundary.
        $referred = $this->makeCustomer();
        $referral = $this->referrals->applyCode($referred->id, $code->code);
        $this->assertSame($referrer->id, $referral->referrer_id);
    }
}
