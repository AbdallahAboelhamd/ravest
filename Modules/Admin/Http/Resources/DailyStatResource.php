<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DailyStatResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'date' => $this->date?->toDateString(),
            'scope' => $this->scope->value,
            'scope_id' => $this->scope_id,
            'orders_count' => $this->orders_count,
            'completed_count' => $this->completed_count,
            'cancelled_count' => $this->cancelled_count,
            'cash_gmv' => (string) $this->cash_gmv,
            'platform_fees' => (string) $this->platform_fees,
            'cash_collected' => (string) $this->cash_collected,
        ];
    }
}
