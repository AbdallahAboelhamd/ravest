<?php

namespace Modules\Notifications\Listeners;

use Modules\Catalog\Events\LaundryApproved;
use Modules\Catalog\Models\Laundry;

/**
 * LaundryApproved / LaundryRejected → notify the laundry owner. Event
 * classes live in the Catalog module; the payload is read defensively.
 */
class NotifyLaundryOwnerOnDecision extends EventToNotification
{
    public function handle(object $event): void
    {
        $laundryId = $event->laundryId ?? $event->id ?? null;

        if ($laundryId === null) {
            return;
        }

        $laundry = Laundry::query()->find($laundryId);

        if ($laundry === null || $laundry->owner_id === null) {
            return;
        }

        $approved = $event instanceof LaundryApproved;

        $this->notifications->push(
            (int) $laundry->owner_id,
            $approved ? 'laundry_approved' : 'laundry_rejected',
            $approved ? 'تم اعتماد المغسلة' : 'لم يتم اعتماد المغسلة',
            $approved ? 'Laundry approved' : 'Laundry not approved',
            $approved
                ? 'مبروك! تم اعتماد مغسلتك ويمكنها استقبال الطلبات.'
                : 'تمت مراجعة مغسلتك ولم يتم اعتمادها. راجع بياناتك وأعد التقديم.',
            $approved
                ? 'Your laundry is approved and can receive orders.'
                : 'Your laundry application was not approved. Please review your details.',
            ['laundry_id' => (int) $laundryId],
        );
    }
}
