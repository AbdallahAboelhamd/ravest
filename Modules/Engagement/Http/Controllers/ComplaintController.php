<?php

namespace Modules\Engagement\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Engagement\Http\Requests\StoreComplaintRequest;
use Modules\Engagement\Http\Resources\ComplaintResource;
use Modules\Engagement\Models\Complaint;
use Modules\Engagement\Services\ComplaintService;
use Modules\Orders\Models\Order;

class ComplaintController extends Controller
{
    public function __construct(private ComplaintService $complaints) {}

    public function store(StoreComplaintRequest $request, Order $order): ComplaintResource
    {
        abort_unless((int) $order->customer_id === (int) $request->user()->id, 403);

        $complaint = $this->complaints->open(
            orderId: $order->id,
            userId: (int) $request->user()->id,
            category: $request->validated('category'),
            description: $request->validated('description'),
            attachments: $request->validated('attachments', []),
        );

        return new ComplaintResource($complaint);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return ComplaintResource::collection(
            Complaint::query()
                ->where('user_id', $request->user()->id)
                ->orderByDesc('id')
                ->paginate(20)
        );
    }

    public function show(Request $request, Complaint $complaint): ComplaintResource
    {
        abort_unless((int) $complaint->user_id === (int) $request->user()->id, 403);

        return new ComplaintResource($complaint);
    }
}
