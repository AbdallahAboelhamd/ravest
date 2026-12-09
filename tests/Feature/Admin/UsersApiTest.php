<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Modules\Identity\Mail\OtpCodeMail;
use Modules\Orders\Models\Order;

class UsersApiTest extends AdminTestCase
{
    public function test_user_listing_requires_users_view(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();

        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->getJson('/api/v1/admin/users')->assertForbidden();

        $viewer = $this->userWithPermission(UserRole::Admin, 'users.view');
        $this->actingAs($viewer)->getJson('/api/v1/admin/users')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_admin_can_show_a_single_user(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $viewer = $this->userWithPermission(UserRole::Admin, 'users.view');

        $this->actingAs($viewer)
            ->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.email', $target->email)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_profile_update_requires_users_manage_and_is_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);

        $customer = $this->userWithRole(UserRole::Customer);
        $this->actingAs($customer)->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'New Name'])
            ->assertForbidden();

        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $this->actingAs($manager)->patchJson("/api/v1/admin/users/{$target->id}", ['name' => 'New Name'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name');

        $this->assertDatabaseHas('audit_logs', ['action' => 'user.updated', 'subject_id' => $target->id]);
    }

    public function test_suspending_a_user_requires_users_suspend_and_is_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $suspender = $this->userWithPermission(UserRole::Admin, 'users.suspend');

        $this->actingAs($suspender)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended'])
            ->assertUnprocessable();

        $this->actingAs($suspender)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'suspended', 'reason' => 'Fraud report'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseHas('users', ['id' => $target->id, 'status' => 'suspended']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.status_changed', 'subject_id' => $target->id]);
    }

    public function test_status_change_is_validated(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $suspender = $this->userWithPermission(UserRole::Admin, 'users.suspend');

        $this->actingAs($suspender)
            ->patchJson("/api/v1/admin/users/{$target->id}/status", ['status' => 'deleted'])
            ->assertUnprocessable();
    }

    public function test_delete_is_a_soft_delete_and_audited(): void
    {
        $target = $this->userWithRole(UserRole::Customer);
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');

        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$target->id}")->assertNoContent();

        $this->assertSoftDeleted('users', ['id' => $target->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deleted', 'subject_id' => $target->id]);
    }

    public function test_an_admin_cannot_delete_themselves(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');

        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$manager->id}")->assertUnprocessable();
        $this->assertNotSoftDeleted(User::find($manager->id));
    }

    public function test_users_index_filters_by_status_role_and_search(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'users.view');
        $suspendedDriver = $this->userWithRole(UserRole::Driver);
        $suspendedDriver->update(['status' => 'suspended']);
        $this->userWithRole(UserRole::Customer);

        $this->actingAs($viewer)->getJson('/api/v1/admin/users?status=suspended')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $suspendedDriver->id);

        $this->actingAs($viewer)->getJson('/api/v1/admin/users?role=driver')
            ->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($viewer)->getJson('/api/v1/admin/users?q='.urlencode($suspendedDriver->email))
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_permanent_delete_requires_suspended_and_no_business_history(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $target = $this->userWithRole(UserRole::Customer);

        // Active account cannot be permanently deleted.
        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$target->id}?permanent=1")
            ->assertUnprocessable();

        $target->update(['status' => 'suspended']);
        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$target->id}?permanent=1")
            ->assertNoContent();

        $this->assertNull(User::withTrashed()->find($target->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.permanently_deleted', 'subject_id' => $target->id]);
    }

    public function test_permanent_delete_blocked_by_order_history(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $customer = $this->userWithRole(UserRole::Customer);
        $customer->update(['status' => 'suspended']);
        Order::factory()->create(['customer_id' => $customer->id]);

        $this->actingAs($manager)->deleteJson("/api/v1/admin/users/{$customer->id}?permanent=1")
            ->assertUnprocessable();

        $this->assertNotNull(User::withTrashed()->find($customer->id));
    }

    public function test_otp_unlock_consumes_pending_codes_with_reason_and_audit(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $target = $this->userWithRole(UserRole::Customer);
        OtpCode::create(['email' => $target->email, 'purpose' => 'login', 'code_hash' => Hash::make('111111'), 'expires_at' => now()->addMinutes(5), 'attempts' => 0]);
        OtpCode::create(['email' => $target->email, 'purpose' => 'reset_password', 'code_hash' => Hash::make('222222'), 'expires_at' => now()->addMinutes(5), 'attempts' => 0]);

        $this->actingAs($manager)->postJson("/api/v1/admin/users/{$target->id}/otp-unlock")
            ->assertUnprocessable();

        $this->actingAs($manager)->postJson("/api/v1/admin/users/{$target->id}/otp-unlock", ['reason' => 'User locked out'])
            ->assertOk()->assertJsonPath('data.consumed_codes', 2);

        $this->assertSame(0, OtpCode::where('email', $target->email)->whereNull('consumed_at')->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.otp_unlocked', 'subject_id' => $target->id]);
    }

    public function test_send_password_reset_emails_otp_without_exposing_password(): void
    {
        Mail::fake();
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $target = $this->userWithRole(UserRole::Customer);

        $this->actingAs($manager)->postJson("/api/v1/admin/users/{$target->id}/send-password-reset", ['reason' => 'Lost access'])
            ->assertOk();

        Mail::assertQueued(OtpCodeMail::class, fn (OtpCodeMail $mail) => $mail->hasTo($target->email));
        $this->assertDatabaseHas('otp_codes', ['email' => $target->email, 'purpose' => 'reset_password', 'consumed_at' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset_sent', 'subject_id' => $target->id]);
    }

    public function test_change_email_updates_and_verifies_with_audit(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $target = $this->userWithRole(UserRole::Customer);
        $target->update(['email_verified_at' => null]);

        $this->actingAs($manager)->patchJson("/api/v1/admin/users/{$target->id}/email", [
            'email' => 'New@Example.com', 'reason' => 'User lost mailbox access',
        ])->assertOk()->assertJsonPath('data.email', 'new@example.com');

        $target->refresh();
        $this->assertSame('new@example.com', $target->email);
        $this->assertNotNull($target->email_verified_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.email_changed', 'subject_id' => $target->id]);
    }

    public function test_change_email_rejects_taken_address(): void
    {
        $manager = $this->userWithPermission(UserRole::Admin, 'users.manage');
        $target = $this->userWithRole(UserRole::Customer);
        $other = $this->userWithRole(UserRole::Customer);

        $this->actingAs($manager)->patchJson("/api/v1/admin/users/{$target->id}/email", [
            'email' => $other->email, 'reason' => 'test',
        ])->assertUnprocessable();
    }

    public function test_admin_can_filter_users_by_city_and_district(): void
    {
        $viewer = $this->userWithPermission(UserRole::Admin, 'users.view');

        foreach ([
            ['city' => 'Riyadh', 'district' => 'Al Olaya'],
            ['city' => 'Riyadh', 'district' => 'Al Nakheel'],
            ['city' => 'Jeddah', 'district' => 'Al Hamra'],
        ] as $attrs) {
            $u = User::factory()->create($attrs);
            $u->assignRole(UserRole::Customer->value);
        }

        $response = $this->actingAs($viewer)->getJson('/api/v1/admin/users?city=Riyadh');
        $response->assertOk();
        $this->assertCount(2, $response->json('data'));
        $this->assertSame('Riyadh', $response->json('data.0.city'));

        $response = $this->actingAs($viewer)
            ->getJson('/api/v1/admin/users?city=Riyadh&district=Al%20Nakheel');
        $this->assertCount(1, $response->json('data'));
        $this->assertSame('Al Nakheel', $response->json('data.0.district'));
    }
}
