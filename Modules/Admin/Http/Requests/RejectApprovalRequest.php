<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RejectApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('approvals.decide') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['resolution_note' => ['required', 'string', 'max:1000']];
    }
}
