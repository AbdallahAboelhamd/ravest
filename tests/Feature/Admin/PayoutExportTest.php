<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Modules\Billing\Enums\PayoutStatus;
use Modules\Billing\Models\Payout;
use Modules\Billing\Models\PayoutAccount;
use Modules\Billing\Models\Wallet;

class PayoutExportTest extends AdminTestCase
{
    public function test_admin_with_payouts_view_can_export_csv(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'payouts.view');
        $wallet = Wallet::factory()->create();
        $account = PayoutAccount::factory()->create();
        Payout::factory()->count(3)->create(['wallet_id' => $wallet->id, 'payout_account_id' => $account->id, 'status' => PayoutStatus::Pending]);
        Payout::factory()->create(['wallet_id' => $wallet->id, 'payout_account_id' => $account->id, 'status' => PayoutStatus::Paid]);

        $response = $this->actingAs($admin)
            ->get('/api/v1/admin/payouts/export?status=pending')
            ->assertOk();

        $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $lines = array_filter(explode("\n", trim($content ?? '')));
        $this->assertSame(4, count($lines), '1 header row + 3 data rows');
        $this->assertStringContainsString('id,payee_type,payee_id,amount,currency,status', $lines[0]);
    }

    public function test_export_without_payouts_view_is_forbidden(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);

        $this->actingAs($customer)
            ->getJson('/api/v1/admin/payouts/export')
            ->assertForbidden();
    }

    public function test_export_requires_auth(): void
    {
        $this->getJson('/api/v1/admin/payouts/export')->assertUnauthorized();
    }
}
