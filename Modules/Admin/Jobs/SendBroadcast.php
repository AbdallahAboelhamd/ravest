<?php

namespace Modules\Admin\Jobs;

use App\Support\Audit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Admin\Models\Broadcast;
use Modules\Admin\Services\BroadcastService;
use Modules\Notifications\Services\NotificationService;

/**
 * Delivers a broadcast to every resolved recipient as an in-app
 * notification + queued FCM push (via NotificationService::push).
 * Recipients are chunked so memory stays flat on large audiences.
 */
class SendBroadcast implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $broadcastId) {}

    public function handle(BroadcastService $broadcasts, NotificationService $notifications): void
    {
        $broadcast = Broadcast::query()->find($this->broadcastId);

        if ($broadcast === null || $broadcast->status !== 'sending') {
            return;
        }

        $data = array_merge(['broadcast_id' => $broadcast->id], $broadcast->data ?? []);
        $sent = 0;

        $broadcasts->recipientQuery($broadcast)
            ->select('id')
            ->chunkById(500, function ($users) use ($broadcast, $notifications, $data, &$sent): void {
                foreach ($users as $user) {
                    $notifications->push(
                        $user->id,
                        'broadcast',
                        $broadcast->title_ar,
                        $broadcast->title_en,
                        $broadcast->body_ar,
                        $broadcast->body_en,
                        $data,
                    );
                    $sent++;
                }
            });

        $broadcast->update([
            'status' => 'sent',
            'sent_count' => $sent,
            'sent_at' => now(),
        ]);

        Audit::record('broadcast.sent', $broadcast, ['status' => 'sending'],
            ['status' => 'sent', 'sent_count' => $sent]);
    }
}
