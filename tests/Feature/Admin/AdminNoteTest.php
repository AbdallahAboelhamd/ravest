<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Modules\Orders\Models\Order;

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
        $admin = $this->userWithPermission(UserRole::Admin, 'users.view');
        $author = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $order = Order::factory()->create();
        $note = $order->adminNotes()->create(['user_id' => $author->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertForbidden();
    }

    public function test_delete_requires_users_view_for_user_notes(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'orders.view');
        $author = $this->userWithPermission(UserRole::Admin, 'users.view');
        $user = User::factory()->create();
        $note = $user->adminNotes()->create(['user_id' => $author->id, 'body' => 'test']);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/admin-notes/{$note->id}")
            ->assertForbidden();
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
}
