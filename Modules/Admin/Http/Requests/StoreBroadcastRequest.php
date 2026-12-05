<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Admin\Models\Broadcast;

class StoreBroadcastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title_ar' => ['required', 'string', 'max:255'],
            'title_en' => ['required', 'string', 'max:255'],
            'body_ar' => ['required', 'string', 'max:2000'],
            'body_en' => ['required', 'string', 'max:2000'],
            'data' => ['nullable', 'array'],
            'audience' => ['required', 'string', Rule::in(Broadcast::AUDIENCES)],
            'zone_id' => ['nullable', 'integer', 'exists:service_zones,id'],
        ];
    }
}
