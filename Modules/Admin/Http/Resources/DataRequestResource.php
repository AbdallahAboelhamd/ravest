<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DataRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'status' => $this->status,
            'note' => $this->note,
            'resolution_note' => $this->resolution_note,
            'user' => $this->whenLoaded('user', fn () => $this->user?->only(['id', 'name', 'email', 'phone'])),
            'requested_by' => $this->whenLoaded('requester', fn () => $this->requester?->only(['id', 'name'])),
            'resolved_by' => $this->whenLoaded('resolver', fn () => $this->resolver?->only(['id', 'name'])),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'has_export' => $this->export_path !== null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
