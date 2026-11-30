<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Camera extends Model
{
    protected $fillable = [
        'camera_code',
        'fingerprint',
        'name',
        'normalized_name',
        'category',
        'region',
        'source_portal',
        'stream_type',
        'stream_url',
        'backup_urls',
        'use_proxy',
        'latitude',
        'longitude',
        'location',
        'status',
        'is_pinned',
        'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'backup_urls' => 'array',
            'use_proxy' => 'boolean',
            'is_pinned' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'last_checked_at' => 'datetime',
        ];
    }

    public function incidents(): HasMany
    {
        return $this->hasMany(CameraIncident::class)->latest('captured_at');
    }

    /**
     * Resolve effective playback URL, mapping RTSP_BRIDGE to configured go2rtc base URL.
     */
    public function getResolvedStreamUrlAttribute(): string
    {
        if ($this->stream_type === 'RTSP_BRIDGE' && str_starts_with(strtolower($this->stream_url), 'rtsp://')) {
            $base = config('cctv.go2rtc_base_url');
            $streamId = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '_', $this->camera_code));

            return "{$base}/api/stream.m3u8?src={$streamId}";
        }

        return $this->stream_url;
    }

    /**
     * Return all known stream URLs (primary + backups) for proxy SSRF allowlist validation.
     *
     * @return array<int, string>
     */
    public function getAllAllowedStreamUrls(): array
    {
        $urls = [$this->stream_url];
        if ($this->stream_type === 'RTSP_BRIDGE') {
            $urls[] = $this->resolved_stream_url;
        }

        foreach ($this->backup_urls ?? [] as $backup) {
            if (is_array($backup) && ! empty($backup['stream_url'])) {
                $urls[] = (string) $backup['stream_url'];
            }
        }

        return array_values(array_unique(array_filter($urls)));
    }
}
