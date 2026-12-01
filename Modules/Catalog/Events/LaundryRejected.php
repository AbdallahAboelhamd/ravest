<?php

namespace Modules\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class LaundryRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $laundryId, public int $ownerId, public ?string $reason) {}
}
