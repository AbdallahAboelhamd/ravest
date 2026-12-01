<?php

namespace Modules\Notifications\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Models\Notification;

/**
 * Push a notification over FCM. Credentials live in .env only
 * (FCM_SERVER_KEY); without them the job logs and exits — the in-app row
 * is the source of truth, push is best-effort.
 */
class SendFcmNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $notificationId) {}

    public function handle(): void
    {
        $notification = Notification::query()->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        $serverKey = (string) config('services.fcm.server_key');

        if ($serverKey === '') {
            Log::info('FCM skipped: no server key configured.', ['notification_id' => $notification->id]);

            return;
        }

        $tokens = $notification->user->devices()->pluck('fcm_token')->all();

        if ($tokens === []) {
            return;
        }

        Http::withToken($serverKey)
            ->post('https://fcm.googleapis.com/fcm/send', [
                'registration_ids' => $tokens,
                'notification' => [
                    'title' => $notification->title_ar,
                    'body' => $notification->body_ar,
                ],
                'data' => array_merge($notification->data ?? [], [
                    'notification_id' => $notification->id,
                    'type' => $notification->type,
                ]),
            ]);
    }
}
