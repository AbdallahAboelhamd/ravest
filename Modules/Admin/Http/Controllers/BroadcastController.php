<?php

namespace Modules\Admin\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Admin\Http\Requests\StoreBroadcastRequest;
use Modules\Admin\Http\Resources\BroadcastResource;
use Modules\Admin\Jobs\SendBroadcast;
use Modules\Admin\Models\Broadcast;
use Modules\Admin\Services\BroadcastService;

class BroadcastController extends Controller
{
    public function __construct(private BroadcastService $broadcasts) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return BroadcastResource::collection(
            Broadcast::query()
                ->with(['zone:id,city,district', 'creator:id,name'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
                ->when($request->filled('audience'), fn ($q) => $q->where('audience', $request->string('audience')->toString()))
                ->latest('id')
                ->paginate(30)
        );
    }

    public function store(StoreBroadcastRequest $request): BroadcastResource
    {
        $data = $request->validated();
        $zoneId = $data['zone_id'] ?? null;
        unset($data['zone_id']);

        $broadcast = Broadcast::query()->create($data + [
            'zone_id' => $zoneId,
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        Audit::record('broadcast.created', $broadcast, null,
            ['audience' => $broadcast->audience, 'zone_id' => $broadcast->zone_id]);

        return new BroadcastResource($broadcast->load(['zone', 'creator']));
    }

    public function show(Broadcast $broadcast): BroadcastResource
    {
        return new BroadcastResource($broadcast->load(['zone', 'creator']));
    }

    public function send(Broadcast $broadcast): BroadcastResource
    {
        abort_unless($broadcast->status === 'draft', 409, 'Only draft broadcasts can be sent.');

        $broadcast->update(['status' => 'sending']);
        SendBroadcast::dispatch($broadcast->id);

        Audit::record('broadcast.dispatch', $broadcast, ['status' => 'draft'], ['status' => 'sending']);

        return new BroadcastResource($broadcast->fresh(['zone', 'creator']));
    }

    public function destroy(Broadcast $broadcast): void
    {
        abort_unless($broadcast->status === 'draft', 409, 'Only draft broadcasts can be deleted.');

        Audit::record('broadcast.deleted', $broadcast, null, ['title_ar' => $broadcast->title_ar]);
        $broadcast->delete();
    }
}
