<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('data_requests.manage') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'type' => ['required', 'string', Rule::in(['export', 'delete'])],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }
}
