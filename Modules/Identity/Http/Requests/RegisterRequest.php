<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'phone' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'string', 'in:ar,en'],
            'role' => ['required', 'string', Rule::in(['customer', 'driver', 'laundry'])],
            'otp_code' => ['required', 'string', 'digits:6'],
        ];
    }
}
