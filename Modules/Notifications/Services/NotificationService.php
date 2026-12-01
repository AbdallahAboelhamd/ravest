<?php

namespace Modules\Notifications\Services;

use Modules\Notifications\Jobs\SendFcmNotification;
use Modules\Notifications\Models\Notification;

/**
 * The ONLY writer of the notifications table (module-contracts.md §5.9):
 * other modules emit events; this module's listeners translate them into
 * an in-app row + a queued FCM job. read_at is the only column ever
 * updated after creation.
 */
class NotificationService
{
    public function push(
        int $userId,
        string $type,
        string $titleAr,
        string $titleEn,
        string $bodyAr,
        string $bodyEn,
        array $data = [],
    ): Notification {
        $notification = Notification::query()->create([
            'user_id' => $userId,
            'type' => $type,
            'title_ar' => $titleAr,
            'title_en' => $titleEn,
            'body_ar' => $bodyAr,
            'body_en' => $bodyEn,
            'data' => $data,
        ]);

        SendFcmNotification::dispatch($notification->id);

        return $notification;
    }

    public function markRead(int $userId, int $notificationId): ?Notification
    {
        $notification = Notification::query()
            ->where('user_id', $userId)
            ->whereKey($notificationId)
            ->first();

        if ($notification === null || $notification->read_at !== null) {
            return $notification;
        }

        $notification->read_at = now();
        $notification->save();

        return $notification;
    }
}
