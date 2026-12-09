<?php

namespace Modules\Admin\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'gender' => $this->gender,
            'avatar' => $this->avatar,
            'locale' => $this->locale,
            'city' => $this->city,
            'district' => $this->district,
            'lat' => $this->lat,
            'lng' => $this->lng,
            'status' => $this->status,
            'roles' => $this->getRoleNames(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
