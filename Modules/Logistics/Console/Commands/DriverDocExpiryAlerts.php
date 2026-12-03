<?php

namespace Modules\Logistics\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Command;
use Modules\Logistics\Models\DriverDocument;
use Modules\Notifications\Models\Notification;
use Modules\Notifications\Services\NotificationService;

/**
 * Daily sweep: warn drivers before an approved document expires, and alert
 * once it has expired (expired docs already drop the driver out of dispatch
 * eligibility and block going online — this just tells them why).
 * Idempotent per document per day via the notifications table.
 */
class DriverDocExpiryAlerts extends Command
{
    protected $signature = 'logistics:driver-doc-expiry';

    protected $description = 'Notify drivers about driver documents expiring soon or already expired.';

    public function handle(NotificationService $notifications): int
    {
        $warningDays = max(1, Settings::int('driver.doc_expiry_warning_days', 14));
        $horizon = now()->addDays($warningDays);

        $documents = DriverDocument::query()
            ->where('status', 'approved')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $horizon)
            ->with('driver.user:id,name')
            ->get();

        $sent = 0;

        foreach ($documents as $document) {
            $user = $document->driver?->user;
            if ($user === null) {
                continue;
            }

            $expired = $document->expires_at->isPast();
            $type = $expired ? 'driver_document_expired' : 'driver_document_expiring';

            // One alert per document per day — the command is safe to re-run.
            $alreadySent = Notification::query()
                ->where('user_id', $user->id)
                ->where('type', $type)
                ->where('created_at', '>=', now()->subDay())
                ->where('data->document_id', $document->id)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $daysLeft = (int) now()->startOfDay()->diffInDays($document->expires_at->copy()->startOfDay(), false);
            $docLabel = $document->type->value ?? (string) $document->type;

            $notifications->push(
                (int) $user->id,
                $type,
                $expired ? 'مستند منتهي الصلاحية' : 'مستندك قرب يخلص',
                $expired ? 'Document expired' : 'Document expiring soon',
                $expired
                    ? "مستند {$docLabel} انتهت صلاحيته — مش هتقدر تستقبل رحلات لحد ما تجدده."
                    : "مستند {$docLabel} هينتهي خلال {$daysLeft} يوم — جددوه عشان تفضل شغال.",
                $expired
                    ? "Your {$docLabel} document has expired — you cannot receive trips until it is renewed."
                    : "Your {$docLabel} document expires in {$daysLeft} day(s) — renew it to keep receiving trips.",
                ['document_id' => $document->id, 'driver_id' => $document->driver_id, 'expires_at' => $document->expires_at->toIso8601String()],
            );

            $sent++;
        }

        $this->info("Doc expiry alerts sent: {$sent}");

        return self::SUCCESS;
    }
}
