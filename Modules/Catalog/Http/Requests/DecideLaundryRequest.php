<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Catalog\Models\Laundry;

class DecideLaundryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('approve', Laundry::class) ?? false;
    }

    public function rules(): array
    {
        return ['reason' => ['sometimes', 'nullable', 'string', 'max:1000']];
    }
}
