<?php

namespace Modules\Admin\Http\Resources;

use App\Support\SettingsRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SettingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $def = SettingsRegistry::get($this->key) ?? [];

        return [
            'key' => $this->key,
            'value' => $this->castValue(),
            'type' => $this->type,
            'group' => $this->group,
            'unit' => $this->unit,
            'min' => $def['min'] ?? null,
            'max' => $def['max'] ?? null,
            'is_public' => (bool) $this->is_public,
            'updated_by' => $this->updated_by,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
