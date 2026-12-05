<?php

namespace Tests\Feature\Engagement;

use Modules\Engagement\Models\SupportMessage;
use Modules\Engagement\Models\SupportTicket;

class SupportTicketApiTest extends EngagementTestCase
{
    public function test_customer_sees_only_own_tickets(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();

        SupportTicket::factory()->create(['user_id' => $owner->id, 'subject' => 'Mine']);
        SupportTicket::factory()->create(['user_id' => $other->id, 'subject' => "{$other->id}'s"]);

        $this->actingAs($owner)
            ->getJson('/api/v1/customer/support/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'Mine');
    }

    public function test_customer_can_add_message_to_own_ticket(): void
    {
        $owner = $this->makeCustomer();
        $ticket = SupportTicket::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->postJson("/api/v1/customer/support/tickets/{$ticket->id}/messages", [
                'message' => 'Any update on this?',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $ticket->id);

        $this->assertSame(1, SupportMessage::where('support_ticket_id', $ticket->id)->count());
        $this->assertSame('Any update on this?', SupportMessage::where('support_ticket_id', $ticket->id)->sole()->message);
    }

    public function test_customer_cannot_add_message_to_another_users_ticket(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $ticket = SupportTicket::factory()->create(['user_id' => $other->id]);

        $this->actingAs($owner)
            ->postJson("/api/v1/customer/support/tickets/{$ticket->id}/messages", [
                'message' => 'Hijack attempt.',
            ])
            ->assertForbidden();

        $this->assertSame(0, SupportMessage::where('support_ticket_id', $ticket->id)->count());
    }

    public function test_add_message_requires_message(): void
    {
        $owner = $this->makeCustomer();
        $ticket = SupportTicket::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->postJson("/api/v1/customer/support/tickets/{$ticket->id}/messages", [])
            ->assertUnprocessable();
    }

    public function test_tickets_index_requires_auth(): void
    {
        $this->getJson('/api/v1/customer/support/tickets')->assertUnauthorized();
    }

    public function test_add_message_requires_auth(): void
    {
        $this->postJson('/api/v1/customer/support/tickets/1/messages', ['message' => 'x'])->assertUnauthorized();
    }
}
