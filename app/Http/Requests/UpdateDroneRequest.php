<?php

namespace App\Http\Requests;

use App\Models\Drone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDroneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->isAdmin();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'drone_model' => ['nullable', 'string', 'max:120'],
            'pilot_name' => ['nullable', 'string', 'max:120'],
            'sector_mission' => ['nullable', 'string', 'max:150'],
            'stream_mode' => ['required', 'string', Rule::in(Drone::STREAM_MODES)],
            'custom_stream_url' => [
                'nullable',
                'string',
                'max:1000',
                'url:http,https',
                Rule::requiredIf(fn (): bool => $this->input('stream_mode') !== 'RTMP_INGEST'),
            ],
            'use_proxy' => ['nullable', 'boolean'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'status' => ['nullable', 'string', Rule::in(Drone::STATUSES)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama unit drone wajib diisi.',
            'stream_mode.in' => 'Mode stream drone tidak valid.',
            'custom_stream_url.required' => 'URL stream wajib diisi untuk mode selain RTMP Mandiri.',
            'custom_stream_url.url' => 'URL stream harus diawali http:// atau https://.',
        ];
    }
}
