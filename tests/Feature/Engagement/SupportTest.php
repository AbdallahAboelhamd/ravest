<?php

namespace Tests\Feature\Engagement;

use Modules\Engagement\Enums\SupportTicketStatus;
use Modules\Engagement\Models\SupportTicket;
use Modules\Engagement\Services\SupportTicketService;
use RuntimeException;

class SupportTest extends EngagementTestCase
{
    private SupportTicketService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(SupportTicketService::class);
    }

    public function test_customer_creates_a_ticket_with_a_first_message(): void
    {
        $customer = $this->makeCustomer();

        $this->actingAs($customer)
            ->postJson('/api/v1/customer/support/tickets', [
                'subject' => 'Where is my order?',
                'category' => 'orders',
                'message' => 'It has not moved in two days.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.priority', 'medium');

        $ticket = SupportTicket::where('user_id', $customer->id)->sole();
        $this->assertSame(SupportTicketStatus::Open, $ticket->status);
        $this->assertSame(1, $ticket->messages()->count());
        $this->assertSame('It has not moved in two days.', $ticket->messages()->sole()->message);
    }

    public function test_a_customer_cannot_read_another_customers_ticket(): void
    {
        $owner = $this->makeCustomer();
        $other = $this->makeCustomer();
        $ticket = $this->service->createTicket($owner->id, 'Subject', 'general', 'medium', 'Hello.');

        $this->actingAs($other)
            ->getJson("/api/v1/customer/support/tickets/{$ticket->id}")
            ->assertForbidden();
    }

    public function test_a_message_from_admin_moves_an_open_ticket_to_in_progress(): void
    {
        $customer = $this->makeCustomer();
        $ticket = $this->service->createTicket($customer->id, 'Subject', 'general', 'medium', 'Hello.');

        $this->service->addMessage($ticket->id, 'admin', 1, 'We are looking into it.');

        $ticket->refresh();
        $this->assertSame(SupportTicketStatus::InProgress, $ticket->status);
    }

    public function test_resolve_then_close_transitions(): void
    {
        $customer = $this->makeCustomer();
        $ticket = $this->service->createTicket($customer->id, 'Subject', 'general', 'medium', 'Hello.');

        $resolved = $this->service->resolve($ticket->id, 1);
        $this->assertSame(SupportTicketStatus::Resolved, $resolved->status);
        $this->assertNotNull($resolved->resolved_at);

        $closed = $this->service->close($ticket->id, 1);
        $this->assertSame(SupportTicketStatus::Closed, $closed->status);
    }

    public function test_messages_on_a_closed_ticket_are_refused(): void
    {
        $customer = $this->makeCustomer();
        $ticket = $this->service->createTicket($customer->id, 'Subject', 'general', 'medium', 'Hello.');
        $this->service->close($ticket->id, 1);

        $this->expectException(RuntimeException::class);
        $this->service->addMessage($ticket->id, 'user', $customer->id, 'One more thing…');
    }
}
