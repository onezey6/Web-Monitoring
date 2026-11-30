<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BulkImportCameraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'payload' => ['required', 'string', 'max:200000'],
            'category' => ['required', 'in:Publik,Kantor'],
            'source_portal' => ['required', 'string', 'max:100'],
            'region' => ['nullable', 'string', 'max:100'],
            'use_proxy' => ['nullable', 'boolean'],
        ];
    }
}
