<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use Modules\Admin\Models\ApprovalRequest;
use Modules\Billing\Models\Wallet;

class ApprovalRequestTest extends AdminTestCase
{
    private function walletWithBalance(string $available = '100.00'): Wallet
    {
        $wallet = Wallet::query()->create([
            'owner_type' => 'platform', 'owner_id' => 0,
            'pending_balance' => '0.00', 'available_balance' => $available, 'currency' => 'SAR',
        ]);

        return $wallet;
    }

    public function test_wallet_adjustment_requires_second_admin_approval(): void
    {
        $maker = $this->userWithPermission(UserRole::Admin, 'wallets.adjust');
        $checker = $this->userWithPermission(UserRole::Admin, 'approvals.decide');
        $wallet = $this->walletWithBalance();

        $created = $this->actingAs($maker)->postJson('/api/v1/admin/approvals', [
            'type' => 'wallet_adjustment', 'wallet_id' => $wallet->id,
            'direction' => 'debit', 'amount' => '25.00', 'reason' => 'Correction for duplicate settlement',
        ]);

        // Nothing moved yet — still pending.
        $created->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertSame('100.00', $wallet->fresh()->available_balance);

        $id = $created->json('data.id');
        $this->actingAs($checker)->postJson("/api/v1/admin/approvals/{$id}/approve")
            ->assertOk()->assertJsonPath('data.status', 'approved');

        $this->assertSame('75.00', $wallet->fresh()->available_balance);
        $this->assertSame('75.00', $wallet->fresh()->transactions()->latest('id')->first()->balance_after);
        $this->assertDatabaseHas('audit_logs', ['action' => 'approval.approved', 'subject_id' => $id]);
    }

    public function test_requester_cannot_approve_own_request(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'wallets.adjust');
        $admin->givePermissionTo('approvals.decide');
        $wallet = $this->walletWithBalance();

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/approvals', [
            'type' => 'wallet_adjustment', 'wallet_id' => $wallet->id,
            'direction' => 'credit', 'amount' => '10.00', 'reason' => 'test',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/admin/approvals/{$id}/approve")
            ->assertForbidden();
    }

    public function test_reject_requires_note_and_blocks_execution(): void
    {
        $maker = $this->userWithPermission(UserRole::Admin, 'wallets.adjust');
        $checker = $this->userWithPermission(UserRole::Admin, 'approvals.decide');
        $wallet = $this->walletWithBalance();

        $id = $this->actingAs($maker)->postJson('/api/v1/admin/approvals', [
            'type' => 'wallet_adjustment', 'wallet_id' => $wallet->id,
            'direction' => 'credit', 'amount' => '50.00', 'reason' => 'test',
        ])->json('data.id');

        $this->actingAs($checker)->postJson("/api/v1/admin/approvals/{$id}/reject", [])
            ->assertUnprocessable();

        $this->actingAs($checker)->postJson("/api/v1/admin/approvals/{$id}/reject", ['resolution_note' => 'No justification'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame('100.00', $wallet->fresh()->available_balance);
        $this->assertSame(0, ApprovalRequest::findOrFail($id)->result_reference_id ?? 0);
    }

    public function test_debit_fails_when_balance_insufficient(): void
    {
        $maker = $this->userWithPermission(UserRole::Admin, 'wallets.adjust');
        $checker = $this->userWithPermission(UserRole::Admin, 'approvals.decide');
        $wallet = $this->walletWithBalance('5.00');

        $id = $this->actingAs($maker)->postJson('/api/v1/admin/approvals', [
            'type' => 'wallet_adjustment', 'wallet_id' => $wallet->id,
            'direction' => 'debit', 'amount' => '50.00', 'reason' => 'test',
        ])->json('data.id');

        $this->actingAs($checker)->postJson("/api/v1/admin/approvals/{$id}/approve")
            ->assertUnprocessable();

        // Still pending — nothing moved.
        $this->assertSame('pending', ApprovalRequest::findOrFail($id)->status);
        $this->assertSame('5.00', $wallet->fresh()->available_balance);
    }
}
