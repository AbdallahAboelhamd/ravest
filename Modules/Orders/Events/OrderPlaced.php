<?php

namespace Modules\Orders\Events;

use App\Support\Money;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

class OrderPlaced implements ShouldDispatchAfterCommit
{
    public function __construct(public int $orderId, public int $customerId, public int $laundryId, public Money $total) {}
}
