<?php

namespace Modules\Logistics\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Modules\Logistics\Enums\DriverDocumentType;

class StoreDriverDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('driver', 'web') ?? false;
    }

    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(DriverDocumentType::class)],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'file_back' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'document_number' => ['nullable', 'string', 'max:64'],
            'issued_at' => ['nullable', 'date'],
            'birth_year' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
