<?php

namespace Modules\LaundryOps\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LaundryCycleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'order_id' => $this->order_id, 'stage' => $this->stage->value, 'started_at' => $this->started_at, 'ended_at' => $this->ended_at];
    }
}
