<?php

namespace Modules\Notifications\Http\Controllers;

use App\Http\Controllers\Controller as BaseController;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Notifications\Http\Resources\NotificationResource;
use Modules\Notifications\Models\Notification;
use Modules\Notifications\Services\NotificationService;

class NotificationController extends BaseController
{
    use AuthorizesRequests;

    public function __construct(private NotificationService $notifications) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $notifications = Notification::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate(30);

        return NotificationResource::collection($notifications);
    }

    public function markRead(Request $request, Notification $notification): NotificationResource
    {
        // IDOR guard: customers may only mark their own notifications read.
        abort_unless((int) $notification->user_id === (int) $request->user()->id, 403);

        return new NotificationResource($this->notifications->markRead((int) $request->user()->id, $notification->id));
    }
}
