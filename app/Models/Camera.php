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
     * Resolve effective playback URL, mapping RTSP_BRIDGE to configured go2rtc base URL
     * and normalizing non-embed YouTube links so iframes never hit X-Frame-Options blocks.
     */
    public function getResolvedStreamUrlAttribute(): string
    {
        if ($this->stream_type === 'RTSP_BRIDGE' && str_starts_with(strtolower($this->stream_url), 'rtsp://')) {
            $base = config('cctv.go2rtc_base_url');
            $streamId = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '_', $this->camera_code));

            return "{$base}/api/stream.m3u8?src={$streamId}";
        }

        return self::normalizeEmbedUrl($this->stream_url);
    }

    /**
     * Normalize YouTube watch/live/short URLs into playable embed URLs with muted autoplay.
     */
    public static function normalizeEmbedUrl(string $url): string
    {
        $trimmed = trim($url);
        if ($trimmed === '') {
            return $trimmed;
        }

        // Preserve channel live_stream embed URLs untouched
        if (str_contains(strtolower($trimmed), '/embed/live_stream')) {
            return $trimmed;
        }

        $videoId = self::extractYouTubeVideoId($trimmed);
        if ($videoId === null) {
            return $trimmed;
        }

        return "https://www.youtube.com/embed/{$videoId}?autoplay=1&mute=1&playsinline=1&rel=0";
    }

    /**
     * Extract an 11-character YouTube video ID from standard watch/live/shorts/embed/youtu.be URLs.
     */
    public static function extractYouTubeVideoId(string $url): ?string
    {
        $trimmed = trim($url);
        if ($trimmed === '' || str_contains(strtolower($trimmed), '/embed/live_stream')) {
            return null;
        }

        if (preg_match('#(?:youtube\.com|youtube-nocookie\.com)/(?:watch\?(?:[^\#]*&)?v=|live/|shorts/|embed/)([A-Za-z0-9_-]{11})(?:[^A-Za-z0-9_-]|$)#i', $trimmed, $m)) {
            return $m[1];
        }

        if (preg_match('#youtu\.be/([A-Za-z0-9_-]{11})(?:[^A-Za-z0-9_-]|$)#i', $trimmed, $m)) {
            return $m[1];
        }

        return null;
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
