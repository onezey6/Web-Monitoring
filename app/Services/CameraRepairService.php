<?php

namespace App\Services;

use App\Models\Camera;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class CameraRepairService
{
    public const CACHE_KEY_LAST_REPAIR = 'cctv:last_repair_summary';

    public function __construct(
        private readonly CctvSourceSyncService $syncService
    ) {}

    /**
     * Normalize non-embed YouTube URLs across the database so iframes never hit X-Frame-Options or Error 153.
     */
    public function repairYouTubeUrls(): int
    {
        $fixed = 0;

        $candidates = Camera::query()
            ->where(function ($q): void {
                $q->where('stream_url', 'like', '%youtube.com/watch%')
                    ->orWhere('stream_url', 'like', '%youtube.com/live/%')
                    ->orWhere('stream_url', 'like', '%youtube.com/shorts/%')
                    ->orWhere('stream_url', 'like', '%youtu.be/%');
            })
            ->get();

        foreach ($candidates as $camera) {
            $normalized = Camera::normalizeEmbedUrl($camera->stream_url);
            if ($normalized !== $camera->stream_url) {
                $camera->update([
                    'stream_url' => $normalized,
                    'stream_type' => 'Embed',
                    'status' => 'Online',
                    'last_checked_at' => now(),
                ]);
                $fixed++;
            }
        }

        if ($fixed > 0) {
            Cache::forget('cctv:kpi_summary');
        }

        return $fixed;
    }

    /**
     * Attempt multi-step repair on a single camera:
     * 1) URL normalization, 2) primary probe, 3) http/https fallback, 4) permanent failover to alive backup_urls.
     *
     * @return array{repaired: bool, action: string, camera: Camera}
     */
    public function repairCamera(Camera $camera): array
    {
        $now = now();
        $trimmed = trim((string) $camera->stream_url);
        $normalized = Camera::normalizeEmbedUrl($trimmed);

        if ($normalized !== $camera->stream_url) {
            $camera->stream_url = $normalized;
            if (str_contains(strtolower($normalized), 'youtube.com/embed/')) {
                $camera->stream_type = 'Embed';
            }
        }

        $primaryUrl = $camera->resolved_stream_url;
        if ($this->probeUrl($primaryUrl)) {
            $camera->status = 'Online';
            $camera->last_checked_at = $now;
            $camera->save();

            return [
                'repaired' => true,
                'action' => 'recovered_primary',
                'camera' => $camera->fresh(),
            ];
        }

        // Try http <-> https fallback for non-YouTube URLs
        $altSchemeUrl = $this->flipSchemeUrl($camera->stream_url);
        if ($altSchemeUrl !== null && $this->probeUrl($altSchemeUrl)) {
            $camera->stream_url = $altSchemeUrl;
            $camera->status = 'Online';
            $camera->last_checked_at = $now;
            $camera->save();

            return [
                'repaired' => true,
                'action' => 'fixed_scheme',
                'camera' => $camera->fresh(),
            ];
        }

        // Try promoting an alive backup stream URL to primary
        $backups = is_array($camera->backup_urls) ? array_values($camera->backup_urls) : [];
        foreach ($backups as $idx => $backup) {
            if (! is_array($backup) || empty($backup['stream_url'])) {
                continue;
            }

            $backupUrl = Camera::normalizeEmbedUrl(trim((string) $backup['stream_url']));
            if (! $this->probeUrl($backupUrl)) {
                continue;
            }

            $oldPrimary = [
                'source_portal' => $camera->source_portal,
                'stream_type' => $camera->stream_type,
                'stream_url' => $camera->stream_url,
            ];

            unset($backups[$idx]);
            $backups[] = $oldPrimary;

            $camera->stream_url = $backupUrl;
            if (! empty($backup['stream_type'])) {
                $camera->stream_type = (string) $backup['stream_type'];
            }
            if (! empty($backup['source_portal'])) {
                $camera->source_portal = (string) $backup['source_portal'];
            }
            $camera->backup_urls = array_values($backups);
            $camera->status = 'Online';
            $camera->last_checked_at = $now;
            $camera->save();

            return [
                'repaired' => true,
                'action' => 'promoted_backup',
                'camera' => $camera->fresh(),
            ];
        }

        $camera->status = 'Offline';
        $camera->last_checked_at = $now;
        $camera->save();

        return [
            'repaired' => false,
            'action' => 'still_offline',
            'camera' => $camera->fresh(),
        ];
    }

    /**
     * Repair offline cameras in batch (or a single targeted camera), with optional portal refresh first.
     *
     * @return array<string, mixed>
     */
    public function repairOfflineBatch(
        int $limit = 60,
        bool $syncSourcesFirst = false,
        ?int $singleCameraId = null
    ): array {
        $fixedYoutube = $this->repairYouTubeUrls();
        $syncSummary = null;

        if ($syncSourcesFirst) {
            $syncSummary = $this->syncService->syncAll();
        }

        if ($singleCameraId !== null) {
            $cameras = Camera::query()->whereKey($singleCameraId)->get();
        } else {
            $safeLimit = max(1, min($limit, 300));
            $cameras = Camera::query()
                ->where('status', 'Offline')
                ->orderBy('last_checked_at')
                ->orderBy('id')
                ->limit($safeLimit)
                ->get();
        }

        $checked = 0;
        $recovered = 0;
        $promotedBackups = 0;
        $fixedSchemes = 0;
        $stillOffline = 0;

        foreach ($cameras as $cam) {
            $checked++;
            $res = $this->repairCamera($cam);
            if ($res['repaired']) {
                $recovered++;
                if ($res['action'] === 'promoted_backup') {
                    $promotedBackups++;
                } elseif ($res['action'] === 'fixed_scheme') {
                    $fixedSchemes++;
                }
            } else {
                $stillOffline++;
            }
        }

        Cache::forget('cctv:kpi_summary');

        $parts = [];
        if ($syncSummary !== null) {
            $parts[] = "Sync portal (+{$syncSummary['created']} baru)";
        }
        if ($fixedYoutube > 0) {
            $parts[] = "{$fixedYoutube} URL YouTube diperbaiki";
        }
        if ($checked > 0) {
            $parts[] = "{$recovered}/{$checked} kamera offline pulih Online";
            if ($promotedBackups > 0) {
                $parts[] = "{$promotedBackups} pindah ke jalur cadangan";
            }
            if ($fixedSchemes > 0) {
                $parts[] = "{$fixedSchemes} ganti protokol HTTP/HTTPS";
            }
            if ($stillOffline > 0) {
                $parts[] = "{$stillOffline} masih offline di sumber";
            }
        } else {
            $parts[] = 'Tidak ada kamera berstatus Offline yang perlu diperbaiki';
        }

        $summary = [
            'repaired_at' => now()->toIso8601String(),
            'repaired_at_human' => now()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s').' WIB',
            'checked' => $checked,
            'recovered' => $recovered,
            'promoted_backups' => $promotedBackups,
            'fixed_schemes' => $fixedSchemes,
            'fixed_youtube' => $fixedYoutube,
            'still_offline' => $stillOffline,
            'synced' => $syncSummary !== null,
            'message' => 'Auto-Repair selesai: '.implode(' · ', $parts).'.',
        ];

        Cache::put(self::CACHE_KEY_LAST_REPAIR, $summary, now()->addDays(7));

        return $summary;
    }

    /**
     * Probe whether a stream/embed URL is currently reachable (including YouTube oEmbed check).
     */
    public function probeUrl(string $url): bool
    {
        $trimmed = trim($url);
        $lower = strtolower($trimmed);

        if (! str_starts_with($lower, 'http://') && ! str_starts_with($lower, 'https://')) {
            return false;
        }

        // Verify YouTube embeddability via official oEmbed (401/403/404 = disabled or unavailable)
        $ytVideoId = Camera::extractYouTubeVideoId($trimmed);
        if ($ytVideoId !== null) {
            try {
                $res = Http::connectTimeout(5)
                    ->timeout(8)
                    ->withOptions(['verify' => false])
                    ->get('https://www.youtube.com/oembed', [
                        'url' => "https://www.youtube.com/watch?v={$ytVideoId}",
                        'format' => 'json',
                    ]);

                return $res->status() === 200;
            } catch (Throwable) {
                return false;
            }
        }

        $isAntiBotPortal = str_contains($lower, 'cctvnusantara.com')
            || str_contains($lower, '99apps.id')
            || str_contains($lower, '/embed/live_stream');

        try {
            $response = Http::connectTimeout(5)
                ->timeout(10)
                ->withHeaders(StreamProxyService::upstreamHeadersFor($trimmed))
                ->withOptions(['stream' => true, 'verify' => false])
                ->get($trimmed);

            $code = $response->status();
            if ($code >= 200 && $code < 400) {
                return true;
            }

            if ($isAntiBotPortal && in_array($code, [403, 429, 503], true)) {
                return true;
            }

            return false;
        } catch (Throwable) {
            return $isAntiBotPortal;
        }
    }

    private function flipSchemeUrl(string $url): ?string
    {
        $lower = strtolower($url);
        if (str_contains($lower, 'youtube.com') || str_contains($lower, 'youtu.be')) {
            return null;
        }
        if (str_starts_with($lower, 'https://')) {
            return 'http://'.substr($url, 8);
        }
        if (str_starts_with($lower, 'http://')) {
            return 'https://'.substr($url, 7);
        }

        return null;
    }
}
