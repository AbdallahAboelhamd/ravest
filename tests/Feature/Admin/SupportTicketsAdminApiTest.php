<?php

namespace Tests\Feature\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Modules\Engagement\Enums\SupportTicketStatus;
use Modules\Engagement\Models\SupportMessage;
use Modules\Engagement\Models\SupportTicket;

class SupportTicketsAdminApiTest extends AdminTestCase
{
    public function test_tickets_index_filters_by_status_and_search(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'support.manage');
        $user = User::factory()->create(['name' => 'Ahmed Customer']);
        $open = SupportTicket::factory()->create(['user_id' => $user->id, 'status' => SupportTicketStatus::Open]);
        SupportTicket::factory()->create(['user_id' => User::factory(), 'status' => SupportTicketStatus::Resolved]);

        $this->actingAs($admin)->getJson('/api/v1/admin/support/tickets')
            ->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($admin)->getJson('/api/v1/admin/support/tickets?status=open')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)
            ->assertJsonPath('data.0.requester.name', 'Ahmed Customer');

        $this->actingAs($admin)->getJson('/api/v1/admin/support/tickets?q=Ahmed')
            ->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_ticket_show_returns_thread(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'support.manage');
        $ticket = SupportTicket::factory()->create(['user_id' => User::factory()]);
        SupportMessage::factory()->create(['support_ticket_id' => $ticket->id, 'sender_type' => 'user']);

        $this->actingAs($admin)->getJson("/api/v1/admin/support/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.messages');
    }

    public function test_admin_reply_adds_admin_message_and_moves_to_in_progress(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'support.manage');
        $ticket = SupportTicket::factory()->create(['user_id' => User::factory(), 'status' => SupportTicketStatus::Open]);

        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/messages", [
            'message' => 'We are looking into it.',
        ])->assertCreated()->assertJsonPath('data.status', 'in_progress');

        $this->assertDatabaseHas('support_messages', [
            'support_ticket_id' => $ticket->id,
            'sender_type' => 'admin',
            'sender_id' => $admin->id,
        ]);
        $this->assertSame(SupportTicketStatus::InProgress, $ticket->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'support_ticket.replied', 'subject_id' => $ticket->id]);
    }

    public function test_admin_can_resolve_and_close_ticket(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'support.manage');
        $ticket = SupportTicket::factory()->create(['user_id' => User::factory(), 'status' => SupportTicketStatus::InProgress]);

        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/resolve")
            ->assertUnprocessable();

        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/resolve", ['reason' => 'Issue fixed'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');

        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/close")
            ->assertOk()->assertJsonPath('data.status', 'closed');

        // Closed tickets reject further admin replies.
        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/messages", [
            'message' => 'hello?',
        ])->assertStatus(409);
    }

    public function test_reply_requires_message_and_permission(): void
    {
        $admin = $this->userWithPermission(UserRole::Admin, 'support.manage');
        $ticket = SupportTicket::factory()->create(['user_id' => User::factory()]);

        $this->actingAs($admin)->postJson("/api/v1/admin/support/tickets/{$ticket->id}/messages", [])
            ->assertUnprocessable();

        $this->actingAs($this->userWithRole(UserRole::Customer))
            ->getJson('/api/v1/admin/support/tickets')->assertForbidden();
    }
}
