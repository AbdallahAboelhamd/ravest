<?php

namespace Modules\Engagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Engagement\Http\Requests\StoreSupportMessageRequest;
use Modules\Engagement\Http\Requests\StoreSupportTicketRequest;
use Modules\Engagement\Http\Resources\SupportTicketResource;
use Modules\Engagement\Models\SupportTicket;
use Modules\Engagement\Services\SupportTicketService;

class SupportTicketController extends Controller
{
    public function __construct(private SupportTicketService $tickets) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return SupportTicketResource::collection(
            SupportTicket::query()
                ->where('user_id', $request->user()->id)
                ->with('messages')
                ->orderByDesc('id')
                ->paginate(20)
        );
    }

    public function store(StoreSupportTicketRequest $request): SupportTicketResource
    {
        $data = $request->validated();

        $ticket = $this->tickets->createTicket(
            userId: (int) $request->user()->id,
            subject: $data['subject'],
            category: $data['category'],
            priority: $data['priority'],
            message: $data['message'],
        );

        return new SupportTicketResource($ticket->load('messages'));
    }

    public function show(Request $request, SupportTicket $ticket): SupportTicketResource
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403);

        return new SupportTicketResource($ticket->load('messages'));
    }

    public function addMessage(StoreSupportMessageRequest $request, SupportTicket $ticket): SupportTicketResource
    {
        abort_unless((int) $ticket->user_id === (int) $request->user()->id, 403);

        $this->tickets->addMessage(
            ticketId: $ticket->id,
            senderType: 'user',
            senderId: (int) $request->user()->id,
            message: $request->validated('message'),
            attachments: $request->validated('attachments', []),
        );

        return new SupportTicketResource($ticket->fresh()->load('messages'));
    }
}
