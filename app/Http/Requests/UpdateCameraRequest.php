<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCameraRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'category' => ['sometimes', 'required', 'in:Publik,Kantor'],
            'region' => ['nullable', 'string', 'max:100'],
            'source_portal' => ['nullable', 'string', 'max:100'],
            'stream_type' => ['nullable', 'string', 'max:40'],
            'stream_url' => [
                'sometimes',
                'required',
                'string',
                'max:4000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $raw = trim((string) $value);
                    $lower = strtolower($raw);
                    if (
                        preg_match('/^\s*(javascript|vbscript|data\s*:\s*text\/html)\s*:/i', $lower) ||
                        preg_match('/<script\b/i', $lower)
                    ) {
                        $fail('Input stream terdeteksi mengandung skrip berbahaya dan ditolak.');
                    }
                },
            ],
            'use_proxy' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'location' => ['sometimes', 'required', 'string', 'max:200'],
            'status' => ['nullable', 'in:Online,Offline'],
        ];
    }
}
