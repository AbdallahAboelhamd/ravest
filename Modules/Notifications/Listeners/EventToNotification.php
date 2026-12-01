<?php

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Modules\Notifications\Services\NotificationService;

/**
 * Base for event → notification listeners. Events from other modules are
 * translated here so no module depends on this one (§5.9). Some listened
 * event classes (Orders/Logistics) do not exist yet — registration uses
 * ::class constants (plain strings) and payloads are read defensively.
 */
abstract class EventToNotification implements ShouldQueue
{
    use Queueable;

    public function __construct(protected NotificationService $notifications) {}
}
