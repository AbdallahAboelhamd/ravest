<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Modules\Admin\Models\AdminNote;
use Modules\Catalog\Models\Laundry;
use Modules\Orders\Models\Order;
use Spatie\Permission\Models\Role;

class AdminNoteTest extends AdminTestCase
{
    public function test_author_can_delete_their_own_note(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();
        $note = $order->adminNotes()->create(['user_id' => $admin->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('admin_notes', ['id' => $note->id]);
    }

    public function test_delete_requires_orders_view_for_order_notes(): void
    {
        // A custom role with a single permission: the seeded Admin role holds
        // every permission, so it would always pass this check.
        $admin = $this->userWithOnly('users.view');
        $order = Order::factory()->create();
        $note = $order->adminNotes()->create(['user_id' => $admin->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
    }

    public function test_delete_requires_users_view_for_user_notes(): void
    {
        $admin = $this->userWithOnly('orders.view');
        $user = User::factory()->create();
        $note = $user->adminNotes()->create(['user_id' => $admin->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertForbidden();

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
    }

    public function test_delete_requires_author(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $other = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();
        $note = $order->adminNotes()->create(['user_id' => $other->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertForbidden();
    }

    public function test_delete_works_when_parent_permanently_deleted(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();
        $note = $order->adminNotes()->create(['user_id' => $admin->id, 'body' => 'test']);

        // Simulate permanent delete by nullifying notable manually.
        $note->update(['notable_type' => null, 'notable_id' => null]);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('admin_notes', ['id' => $note->id]);
    }

    public function test_delete_returns_conflict_for_an_unsupported_noteable_type(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $laundry = Laundry::factory()->create();

        $note = AdminNote::create([
            'user_id' => $admin->id,
            'notable_type' => $laundry->getMorphClass(),
            'notable_id' => $laundry->id,
            'body' => 'test',
        ]);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertStatus(409);

        $this->assertDatabaseHas('admin_notes', ['id' => $note->id]);
    }

    /**
     * Builds a user whose only permission is the one given, so the per-entity
     * permission gate is actually exercised instead of satisfied by the
     * all-powerful seeded Admin role.
     */
    private function userWithOnly(string $permission): User
    {
        $role = Role::findOrCreate('notes_test', 'web');
        $role->syncPermissions([$permission]);

        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
