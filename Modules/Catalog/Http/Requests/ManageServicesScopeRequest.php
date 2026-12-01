<?php

namespace Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Modules\Catalog\Models\Laundry;

class ManageServicesScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $laundry = Laundry::query()->find($this->query('laundry_id'));

        return $laundry !== null && ($this->user()?->can('manageServices', $laundry) ?? false);
    }

    public function rules(): array
    {
        return ['laundry_id' => ['required', 'integer', 'exists:laundries,id']];
    }
}
