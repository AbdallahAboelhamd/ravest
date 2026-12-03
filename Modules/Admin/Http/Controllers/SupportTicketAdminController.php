<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\AdminSupportReplyRequest;
use Modules\Admin\Http\Requests\ResolveSupportTicketRequest;
use Modules\Admin\Http\Resources\AdminSupportTicketResource;
use Modules\Engagement\Models\SupportTicket;
use Modules\Engagement\Services\SupportTicketService;
use RuntimeException;

class SupportTicketAdminController extends Controller
{
    public function __construct(private SupportTicketService $tickets) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $tickets = SupportTicket::query()
            ->with('user:id,name,email,phone')
            ->withCount('messages')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')->toString()))
            ->when($request->filled('priority'), fn ($q) => $q->where('priority', $request->string('priority')->toString()))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $q->where(fn ($inner) => $inner
                    ->where('subject', 'like', $term)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $term)->orWhere('email', 'like', $term)));
            })
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->paginate(20);

        return AdminSupportTicketResource::collection($tickets);
    }

    public function show(SupportTicket $ticket): AdminSupportTicketResource
    {
        return new AdminSupportTicketResource(
            $ticket->load(['user:id,name,email,phone', 'messages'])
        );
    }

    public function reply(AdminSupportReplyRequest $request, SupportTicket $ticket): JsonResponse
    {
        try {
            $message = $this->tickets->addMessage(
                $ticket->id,
                'admin',
                (int) $request->user()->id,
                $request->validated('message'),
            );
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('support_ticket.replied', $ticket, null, ['message_id' => $message->id]);

        return response()->json(['data' => ['message_id' => $message->id, 'status' => $ticket->fresh()->status->value]], 201);
    }

    public function resolve(ResolveSupportTicketRequest $request, SupportTicket $ticket): AdminSupportTicketResource
    {
        try {
            $resolved = $this->tickets->resolve($ticket->id, (int) $request->user()->id);
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('support_ticket.resolved', $ticket, ['status' => $ticket->status->value],
            ['status' => $resolved->status->value, 'reason' => $request->validated('reason')]);

        return new AdminSupportTicketResource($resolved->load('user:id,name,email,phone'));
    }

    public function close(SupportTicket $ticket): AdminSupportTicketResource
    {
        try {
            $closed = $this->tickets->close($ticket->id, (int) request()->user()->id);
        } catch (RuntimeException $e) {
            abort(409, $e->getMessage());
        }

        Audit::record('support_ticket.closed', $ticket, ['status' => $ticket->status->value],
            ['status' => $closed->status->value]);

        return new AdminSupportTicketResource($closed->load('user:id,name,email,phone'));
    }
}
