<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Logistics\Http\Resources\DriverDocumentResource;

class AdminDriverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
                'phone' => $this->user->phone,
            ]),
            'vehicle_type' => $this->vehicle_type?->value,
            'plate_number' => $this->plate_number,
            'availability' => $this->availability,
            'status' => $this->status?->value,
            'rating_avg' => $this->rating_avg,
            'rating_count' => $this->rating_count,
            'documents' => $this->whenLoaded('documents', fn () => DriverDocumentResource::collection($this->documents)),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
