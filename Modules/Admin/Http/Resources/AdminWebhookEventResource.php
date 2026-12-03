<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminWebhookEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'gateway' => $this->gateway,
            'event_id' => $this->event_id,
            'status' => $this->status,
            'received_at' => $this->received_at,
            'processed_at' => $this->processed_at,
            'payload' => $this->payload,
            'created_at' => $this->created_at,
        ];
    }
}
