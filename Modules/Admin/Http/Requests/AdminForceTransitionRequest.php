<?php

namespace Modules\Admin\Http\Requests;

use App\Enums\OrderStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminForceTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('orders.force_transition') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'to' => ['required', 'string', Rule::enum(OrderStatus::class)],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
