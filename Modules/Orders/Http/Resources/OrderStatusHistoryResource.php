<?php

namespace Modules\Orders\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Orders\Models\OrderStatusHistory;

/** @mixin OrderStatusHistory */
class OrderStatusHistoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'from_status' => $this->from_status?->value,
            'to_status' => $this->to_status?->value,
            'actor_role' => $this->actor_role?->value,
            'note' => $this->note,
            'created_at' => $this->created_at,
        ];
    }
}
