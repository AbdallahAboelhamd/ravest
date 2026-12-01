<?php

namespace Modules\Notifications\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Models\Notification;
use Modules\Notifications\Services\FcmClient;

/**
 * Push a notification over FCM HTTP v1 (service-account OAuth2 — the legacy
 * server-key API is dead). Credentials: FCM_CREDENTIALS_PATH /
 * FCM_CREDENTIALS_JSON in .env only. Without them the job logs and exits —
 * the in-app row is the source of truth, push is best-effort.
 * Unregistered device tokens are pruned on UNREGISTERED responses.
 */
class SendFcmNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $notificationId) {}

    public function handle(FcmClient $fcm): void
    {
        $notification = Notification::query()->with('user.devices')->find($this->notificationId);

        if ($notification === null) {
            return;
        }

        if (! $fcm->isConfigured()) {
            Log::info('FCM skipped: no credentials configured.', ['notification_id' => $notification->id]);

            return;
        }

        $user = $notification->user;
        if ($user === null) {
            return;
        }

        $locale = $user->locale === 'en' ? 'en' : 'ar';
        $title = ($notification->{"title_{$locale}"} ?? '') ?: $notification->title_ar;
        $body = ($notification->{"body_{$locale}"} ?? '') ?: $notification->body_ar;

        $data = array_merge($notification->data ?? [], [
            'notification_id' => (string) $notification->id,
            'type' => (string) $notification->type,
        ]);

        foreach ($user->devices as $device) {
            $result = $fcm->sendToToken(
                (string) $device->fcm_token,
                (string) $title,
                (string) $body,
                $data,
                (string) $device->platform,
            );

            if ($result === 'invalid_token') {
                $device->delete();
            }
        }
    }
}
