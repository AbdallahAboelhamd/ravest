<?php

namespace Modules\Logistics\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverDocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'status' => $this->status,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'document_number' => $this->document_number,
            'issued_at' => $this->issued_at?->toDateString(),
            'birth_year' => $this->birth_year,
            'has_back_file' => $this->file_back_path !== null,
            'rejection_reason' => $this->rejection_reason,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'is_current' => (bool) $this->is_current,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
