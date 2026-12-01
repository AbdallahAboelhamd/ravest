<?php

namespace Modules\Catalog\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class LaundryApproved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public int $laundryId, public int $ownerId) {}
}
