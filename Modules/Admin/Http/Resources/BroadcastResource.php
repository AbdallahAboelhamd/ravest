<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Admin\Models\Broadcast;

/** @mixin Broadcast */
class BroadcastResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title_ar' => $this->title_ar,
            'title_en' => $this->title_en,
            'body_ar' => $this->body_ar,
            'body_en' => $this->body_en,
            // Named `payload`, not `data` — a top-level `data` key collides
            // with Laravel's resource wrapper and disables it.
            'payload' => $this->data,
            'audience' => $this->audience,
            'zone' => $this->whenLoaded('zone', fn () => ['id' => $this->zone->id, 'city' => $this->zone->city, 'district' => $this->zone->district]),
            'zone_id' => $this->zone_id,
            'status' => $this->status,
            'sent_count' => $this->sent_count,
            'created_by' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
