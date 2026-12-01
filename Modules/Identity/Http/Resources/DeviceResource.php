<?php

namespace Modules\Identity\Http\Resources;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Device */
class DeviceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'platform' => $this->platform,
            'device_id' => $this->device_id,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }
}
