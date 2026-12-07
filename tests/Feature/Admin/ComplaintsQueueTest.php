<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Support\Money;
use Modules\Billing\Models\OrderSettlement;
use Modules\Billing\Models\Payment;
use Modules\Billing\Models\Wallet;
use Modules\Billing\Services\SettlementService;
use Modules\Engagement\Enums\ComplaintStatus;
use Modules\Engagement\Services\ComplaintService;
use Modules\Orders\Database\Factories\OrderFactory;

class ComplaintsQueueTest extends AdminTestCase
{
    public function test_queue_requires_complaints_view_and_filters_by_status(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);
        app(ComplaintService::class)->open($order->id, $customer->id, 'damaged_items', 'Torn shirt.');

        $stranger = $this->userWithRole(UserRole::Customer);
        $this->actingAs($stranger)->getJson('/api/v1/admin/complaints')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::Admin, 'complaints.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/complaints?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'pending');
    }

    public function test_admin_resolves_with_refund_and_the_full_chain_runs(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id, 'platform_fee' => '3.00']);
        Payment::create([
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'type' => 'charge',
            'gateway' => 'fake',
            'amount' => '3.00',
            'currency' => 'SAR',
            'status' => 'paid',
            'gateway_ref' => 'fake-charge-1',
            'paid_at' => now(),
        ]);
        app(SettlementService::class)->settle($order->id);

        $complaint = app(ComplaintService::class)->open($order->id, $customer->id, 'damaged_items', 'Torn.');
        $admin = $this->userWithPermission(UserRole::Admin, 'complaints.manage');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/resolve", [
                'resolution' => 'Full refund granted.',
                'liability' => 'laundry',
                'refund_amount' => '3.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        // Refund payment + settlement reversal + platform wallet clawed back.
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('type', 'refund')->count());
        $this->assertSame('reversed', OrderSettlement::where('order_id', $order->id)->sole()->status);
        $this->assertSame('0.00', (string) Wallet::where('owner_type', 'platform')->sole()->pending_balance);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'complaint.resolved',
            'subject_id' => $complaint->id,
            'actor_user_id' => $admin->id,
        ]);
    }

    public function test_resolve_requires_liability_and_a_non_negative_refund(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);
        $complaint = app(ComplaintService::class)->open($order->id, $customer->id, 'late_delivery', 'Late.');
        $admin = $this->userWithPermission(UserRole::Admin, 'complaints.manage');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/resolve", ['resolution' => 'Ok.'])
            ->assertUnprocessable();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/resolve", [
                'resolution' => 'Ok.', 'liability' => 'laundry', 'refund_amount' => '-5',
            ])
            ->assertUnprocessable();
    }

    public function test_resolving_a_resolved_complaint_conflicts(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);
        $complaint = app(ComplaintService::class)->open($order->id, $customer->id, 'late_delivery', 'Late.');
        app(ComplaintService::class)->resolve($complaint->id, 'Done.', 'none', Money::zero(), 1);

        $admin = $this->userWithPermission(UserRole::Admin, 'complaints.manage');
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/resolve", ['resolution' => 'Again.', 'liability' => 'none'])
            ->assertConflict();
    }

    public function test_admin_rejects_without_money_movement(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);
        $complaint = app(ComplaintService::class)->open($order->id, $customer->id, 'late_delivery', 'Late.');
        $admin = $this->userWithPermission(UserRole::Admin, 'complaints.manage');

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/reject", ['resolution' => 'Outside policy.'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertSame(0, Payment::where('type', 'refund')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'complaint.rejected', 'subject_id' => $complaint->id]);
        $this->assertSame(ComplaintStatus::Rejected, $complaint->refresh()->status);
    }

    public function test_admin_staff_cannot_refund_through_a_complaint(): void
    {
        $customer = $this->userWithRole(UserRole::Customer);
        $order = OrderFactory::new()->create(['customer_id' => $customer->id]);
        $complaint = app(ComplaintService::class)->open($order->id, $customer->id, 'damaged_items', 'Torn.');

        // complaints.manage alone must not move money — orders.refund required.
        $staff = $this->userWithPermission(UserRole::AdminStaff, 'complaints.manage');

        $this->actingAs($staff)
            ->patchJson("/api/v1/admin/complaints/{$complaint->id}/resolve", [
                'resolution' => 'Refund.',
                'liability' => 'laundry',
                'refund_amount' => '1.00',
            ])
            ->assertForbidden();
    }
}
