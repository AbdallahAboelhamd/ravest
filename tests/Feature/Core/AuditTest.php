<?php

namespace Tests\Feature\Core;

use App\Enums\ActorRole;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Actor;
use App\Support\Audit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_records_diff_only_for_changed_fields(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);

        Audit::record('user.update', $user,
            ['name' => 'Old Name', 'email' => 'a@b.c', 'unchanged' => 'x'],
            ['name' => 'New Name', 'email' => 'a@b.c', 'unchanged' => 'x'],
            Actor::admin(1),
        );

        $log = AuditLog::latest()->first();

        $this->assertSame(['name' => 'Old Name'], $log->old_value);
        $this->assertSame(['name' => 'New Name'], $log->new_value);
        $this->assertSame('user.update', $log->action);
        $this->assertSame(ActorRole::Admin, $log->actor_role);
    }

    public function test_strips_sensitive_fields_from_values(): void
    {
        $user = User::factory()->create();

        Audit::record('user.update', $user,
            ['password' => 'secret-old', 'name' => 'A'],
            ['password' => 'secret-new', 'name' => 'B'],
            Actor::admin(1),
        );

        $log = AuditLog::latest()->first();

        $this->assertSame(['name' => 'A'], $log->old_value);
        $this->assertSame(['name' => 'B'], $log->new_value);
    }

    public function test_system_actor_when_no_auth_user(): void
    {
        Audit::record('system.test', 'manual', null, ['k' => 'v']);

        $log = AuditLog::latest()->first();

        $this->assertSame(ActorRole::System, $log->actor_role);
        $this->assertNull($log->actor_user_id);
    }

    public function test_uses_authenticated_user_role_when_present(): void
    {
        $user = User::factory()->create();
        $user->assignRole('customer');
        $this->actingAs($user);

        Audit::record('user.test', $user, null, ['x' => 1]);

        $log = AuditLog::latest()->first();

        $this->assertSame($user->id, $log->actor_user_id);
        $this->assertSame(ActorRole::Customer, $log->actor_role);
    }
}
