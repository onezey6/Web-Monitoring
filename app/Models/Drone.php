<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Drone extends Model
{
    use HasFactory;

    public const STREAM_MODES = [
        'RTMP_INGEST',
        'HLS',
        'WEBRTC',
        'YOUTUBE_EMBED',
    ];

    public const STATUSES = [
        'Live',
        'Standby',
        'Offline',
    ];

    protected $fillable = [
        'drone_code',
        'name',
        'drone_model',
        'pilot_name',
        'sector_mission',
        'stream_mode',
        'stream_key',
        'custom_stream_url',
        'use_proxy',
        'latitude',
        'longitude',
        'altitude_m',
        'heading_deg',
        'speed_kmh',
        'battery_pct',
        'status',
        'notes',
        'last_live_at',
        'gps_updated_at',
    ];

    protected $appends = [
        'rtmp_server_url',
        'rtmp_ingest_url',
        'hls_playback_url',
        'webrtc_playback_url',
        'resolved_playback_url',
    ];

    protected function casts(): array
    {
        return [
            'use_proxy' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
            'altitude_m' => 'float',
            'heading_deg' => 'integer',
            'speed_kmh' => 'float',
            'battery_pct' => 'integer',
            'last_live_at' => 'datetime',
            'gps_updated_at' => 'datetime',
        ];
    }

    /**
     * Generate the next sequential drone code (DRN-001, DRN-002, ...).
     */
    public static function generateNextCode(): string
    {
        $maxNum = 0;
        $codes = self::query()->pluck('drone_code');

        foreach ($codes as $code) {
            if (preg_match('/^DRN-(\d+)$/i', (string) $code, $matches)) {
                $num = (int) $matches[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }

        return sprintf('DRN-%03d', $maxNum + 1);
    }

    /**
     * Generate a clean, URL-safe unique RTMP stream key for a drone unit.
     */
    public static function generateStreamKey(?string $droneCode = null): string
    {
        $slug = $droneCode
            ? strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $droneCode))
            : 'drn';
        $slug = trim($slug, '-');

        return $slug.'-'.strtolower(Str::random(10));
    }

    /**
     * Base RTMP server URL for apps that split Server URL and Stream Key (e.g., OBS).
     */
    public function getRtmpServerUrlAttribute(): string
    {
        $host = (string) config('cctv.drone.rtmp_host', '100.11.3.55');
        $port = (int) config('cctv.drone.rtmp_port', 1935);
        $app = trim((string) config('cctv.drone.rtmp_app', 'drone'), '/');

        return "rtmp://{$host}:{$port}/{$app}";
    }

    /**
     * Full single-field RTMP ingest URL ready to paste into DJI Pilot / DJI Fly.
     */
    public function getRtmpIngestUrlAttribute(): string
    {
        return $this->rtmp_server_url.'/'.$this->stream_key;
    }

    /**
     * MediaMTX HLS playback URL for RTMP_INGEST mode.
     */
    public function getHlsPlaybackUrlAttribute(): string
    {
        $base = rtrim((string) config('cctv.drone.hls_base_url', 'http://100.11.3.55:8888'), '/');
        $app = trim((string) config('cctv.drone.rtmp_app', 'drone'), '/');

        return "{$base}/{$app}/{$this->stream_key}/index.m3u8";
    }

    /**
     * MediaMTX WebRTC low-latency viewer URL for RTMP_INGEST mode.
     */
    public function getWebrtcPlaybackUrlAttribute(): string
    {
        $base = rtrim((string) config('cctv.drone.webrtc_base_url', 'http://100.11.3.55:8889'), '/');
        $app = trim((string) config('cctv.drone.rtmp_app', 'drone'), '/');

        return "{$base}/{$app}/{$this->stream_key}/";
    }

    /**
     * Effective playback URL based on stream_mode (MediaMTX HLS, custom HLS, WebRTC, or normalized YouTube embed).
     */
    public function getResolvedPlaybackUrlAttribute(): string
    {
        if ($this->stream_mode === 'RTMP_INGEST') {
            return $this->hls_playback_url;
        }

        $custom = trim((string) ($this->custom_stream_url ?? ''));
        if ($custom === '') {
            return $this->hls_playback_url;
        }

        if ($this->stream_mode === 'YOUTUBE_EMBED') {
            return Camera::normalizeEmbedUrl($custom);
        }

        return $custom;
    }

    /**
     * Resolve signing secret for MediaMTX playback token HMAC verification.
     */
    public static function signingSecret(): string
    {
        $configured = trim((string) config('cctv.drone.auth_secret', ''));

        return $configured !== '' ? $configured : (string) config('app.key', '');
    }

    /**
     * Generate a short-lived HMAC playback token bound to a specific drone stream key.
     */
    public static function generatePlaybackToken(string $streamKey, int $ttlSeconds = 21600): string
    {
        $exp = time() + max(60, $ttlSeconds);
        $sig = hash_hmac('sha256', "{$streamKey}|{$exp}", self::signingSecret());

        return "{$exp}.{$sig}";
    }

    /**
     * Verify a signed MediaMTX playback token for the given drone stream key.
     */
    public static function verifyPlaybackToken(string $streamKey, string $token): bool
    {
        $parts = explode('.', trim($token), 2);
        if (count($parts) !== 2 || ! ctype_digit($parts[0])) {
            return false;
        }

        $exp = (int) $parts[0];
        if ($exp < time()) {
            return false;
        }

        $expected = hash_hmac('sha256', "{$streamKey}|{$exp}", self::signingSecret());

        return hash_equals($expected, $parts[1]);
    }

    /**
     * Safely append a query parameter to a URL without duplicating existing keys.
     */
    public static function appendQueryParam(string $url, string $key, string $value): string
    {
        if (preg_match('/(?:^|[?&])'.preg_quote($key, '/').'=/', $url) === 1) {
            return $url;
        }

        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.rawurlencode($key).'='.rawurlencode($value);
    }

    /**
     * Signed WHEP endpoint URL for authenticated Command Center users.
     */
    public function getSignedWebrtcWhepUrlAttribute(): string
    {
        $base = rtrim($this->webrtc_playback_url, '/').'/whep';

        return self::appendQueryParam($base, 'mt', self::generatePlaybackToken($this->stream_key));
    }

    /**
     * Signed HLS playlist URL for server-side MediaMTX polling & proxy requests.
     */
    public function getSignedHlsPlaybackUrlAttribute(): string
    {
        return self::appendQueryParam($this->hls_playback_url, 'mt', self::generatePlaybackToken($this->stream_key, 900));
    }

    /**
     * Scoped WHEP endpoint URL bound to an active expiring guest share link token.
     */
    public function shareWebrtcWhepUrl(string $shareToken): string
    {
        $base = rtrim($this->webrtc_playback_url, '/').'/whep';

        return self::appendQueryParam($base, 'st', $shareToken);
    }

    /**
     * Deterministic per-drone HMAC token for Pilot GPS Companion updates (rotates automatically if stream_key changes).
     */
    public static function generateGpsToken(string $streamKey): string
    {
        return substr(hash_hmac('sha256', "gps|{$streamKey}", self::signingSecret()), 0, 32);
    }

    /**
     * Verify Pilot GPS Companion token against the drone's current stream_key.
     */
    public static function verifyGpsToken(string $streamKey, string $token): bool
    {
        if (trim($token) === '') {
            return false;
        }

        return hash_equals(self::generateGpsToken($streamKey), trim($token));
    }

    /**
     * Direct mobile-friendly URL for the field pilot to stream live GPS coordinates from their phone.
     */
    public function getGpsCompanionUrlAttribute(): string
    {
        return route('drone.gps.companion', [
            'streamKey' => $this->stream_key,
            't' => self::generateGpsToken($this->stream_key),
        ]);
    }

    /**
     * Return all allowlisted stream URLs for SSRF protection on the drone stream proxy.
     *
     * @return array<int, string>
     */
    public function getAllAllowedStreamUrls(): array
    {
        $urls = [
            $this->hls_playback_url,
            $this->resolved_playback_url,
        ];

        if (! empty($this->custom_stream_url)) {
            $urls[] = (string) $this->custom_stream_url;
        }

        return array_values(array_unique(array_filter($urls)));
    }

    public function logs(): HasMany
    {
        return $this->hasMany(DroneLog::class);
    }

    public function shareLinks(): HasMany
    {
        return $this->hasMany(DroneShareLink::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(DroneReport::class);
    }
}
