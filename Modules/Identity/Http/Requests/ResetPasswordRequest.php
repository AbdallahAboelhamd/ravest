<?php

namespace Modules\Identity\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255'],
            'otp_code' => ['required_without:reset_token', 'string', 'digits:6'],
            'reset_token' => ['required_without:otp_code', 'string', 'max:128'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ];
    }
}
