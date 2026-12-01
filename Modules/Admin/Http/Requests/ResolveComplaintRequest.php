<?php

namespace Modules\Admin\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ResolveComplaintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'resolution' => ['required', 'string', 'max:5000'],
            'liability' => ['required', Rule::in(['laundry', 'driver', 'platform', 'none'])],
            'refund_amount' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
        ];
    }
}
