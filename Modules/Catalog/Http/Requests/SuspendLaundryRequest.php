<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SuspendLaundryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('laundries.manage') ?? false;
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:1000']];
    }
}
