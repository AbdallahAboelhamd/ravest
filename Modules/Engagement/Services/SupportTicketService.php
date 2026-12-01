<?php

namespace Modules\Engagement\Services;

use Illuminate\Support\Facades\DB;
use Modules\Engagement\Enums\SupportTicketStatus;
use Modules\Engagement\Models\SupportMessage;
use Modules\Engagement\Models\SupportTicket;
use RuntimeException;

/**
 * General support (distinct from order complaints): tickets + threaded
 * messages. Customers see only their own tickets — ownership is enforced
 * by the controllers via these methods.
 */
class SupportTicketService
{
    public function createTicket(int $userId, string $subject, string $category, string $priority, ?string $message = null): SupportTicket
    {
        return DB::transaction(function () use ($userId, $subject, $category, $priority, $message) {
            $ticket = SupportTicket::query()->create([
                'user_id' => $userId,
                'subject' => $subject,
                'category' => $category,
                'priority' => $priority,
                'status' => SupportTicketStatus::Open,
                'created_by' => $userId,
            ]);

            if ($message !== null && $message !== '') {
                $this->addMessage($ticket->id, 'user', $userId, $message);
            }

            return $ticket;
        });
    }

    public function addMessage(int $ticketId, string $senderType, int $senderId, string $message, array $attachments = []): SupportMessage
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);

        if ($ticket->status === SupportTicketStatus::Closed) {
            throw new RuntimeException('This ticket is closed.');
        }

        if ($ticket->status === SupportTicketStatus::Open && $senderType === 'admin') {
            $ticket->status = SupportTicketStatus::InProgress;
            $ticket->save();
        }

        return SupportMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'sender_type' => $senderType,
            'sender_id' => $senderId,
            'message' => $message,
            'attachments' => $attachments,
        ]);
    }

    public function resolve(int $ticketId, int $resolvedBy): SupportTicket
    {
        return $this->transition($ticketId, SupportTicketStatus::Resolved, $resolvedBy);
    }

    public function close(int $ticketId, int $closedBy): SupportTicket
    {
        return $this->transition($ticketId, SupportTicketStatus::Closed, $closedBy);
    }

    private function transition(int $ticketId, SupportTicketStatus $status, int $actorId): SupportTicket
    {
        $ticket = SupportTicket::query()->findOrFail($ticketId);

        if ($ticket->status === SupportTicketStatus::Closed) {
            throw new RuntimeException('This ticket is already closed.');
        }

        $ticket->status = $status;

        if ($status === SupportTicketStatus::Resolved) {
            $ticket->resolved_at = now();
            $ticket->resolved_by = $actorId;
        }

        $ticket->save();

        return $ticket;
    }
}
