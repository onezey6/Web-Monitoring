<?php

namespace App\Services\CctvAdapters;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TrafikLiveAdapter extends AbstractPortalAdapter
{
    private const ENDPOINTS = [
        'DKI Jakarta' => 'https://trafik.live/assets/asset-cctv-5GLR6ERY.json',
        'Bali' => 'https://trafik.live/assets/asset-cctv-bali-ZTN6ETTY.json',
        'Surabaya' => 'https://trafik.live/assets/asset-cctv-surabaya-SPZJT2DP.json',
        'Kuala Lumpur' => 'https://trafik.live/assets/asset-cctv-kl-XE53E4O4.json',
        'Singapura' => 'https://trafik.live/assets/asset-cctv-sg-C4CR7BX2.json',
    ];

    public function portalKey(): string
    {
        return 'trafik.live';
    }

    public function portalName(): string
    {
        return 'Trafik.live';
    }

    public function fetchFeeds(): array
    {
        $timeout = (int) config('cctv.sync.timeout', 6);
        $userAgent = (string) config('cctv.sync.user_agent');

        try {
            $responses = Http::pool(fn (Pool $pool) => collect(self::ENDPOINTS)->map(
                fn (string $url, string $region) => $pool->as($region)
                    ->connectTimeout(3)
                    ->timeout($timeout)
                    ->withHeaders([
                        'User-Agent' => $userAgent,
                        'Referer' => 'https://trafik.live/cctv',
                    ])
                    ->withOptions(['verify' => false])
                    ->get($url)
            )->all());

            $items = [];
            foreach ($responses as $defaultRegion => $response) {
                if ($response instanceof Throwable || ! $response->successful()) {
                    continue;
                }
                $json = $response->json();
                if (! is_array($json)) {
                    continue;
                }

                $cams = $json['cams'] ?? $json['cameras'] ?? $json['data'] ?? [];
                if (! is_array($cams)) {
                    continue;
                }

                foreach ($cams as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $baseName = trim((string) ($row['name'] ?? $row['title'] ?? ''));
                    if ($baseName === '') {
                        continue;
                    }

                    $location = trim((string) ($row['sub'] ?? $row['location'] ?? $defaultRegion));
                    $lat = $row['lat'] ?? $row['latitude'] ?? null;
                    $lng = $row['lng'] ?? $row['longitude'] ?? null;

                    // Parse trafik.live `views` array: [[label, stream_url, fallback_url, optional_mode], ...]
                    $views = $row['views'] ?? null;
                    if (is_array($views) && $views !== []) {
                        $firstView = $views[0];
                        if (is_array($firstView) && ! empty($firstView[1]) && is_string($firstView[1])) {
                            $viewLabel = ! empty($firstView[0]) && $firstView[0] !== 'Kamera'
                                ? " ({$firstView[0]})"
                                : '';

                            $items[] = [
                                'name' => $baseName . $viewLabel,
                                'region' => $defaultRegion,
                                'location' => $location ?: $defaultRegion,
                                'source_portal' => $this->portalKey(),
                                'category' => 'Publik',
                                'stream_url' => trim($firstView[1]),
                                'stream_type' => null,
                                'latitude' => $lat,
                                'longitude' => $lng,
                                'status' => 'Online',
                            ];
                        }
                        continue;
                    }

                    $url = $row['stream_url'] ?? $row['hls'] ?? $row['url'] ?? null;
                    if (is_string($url) && trim($url) !== '') {
                        $items[] = [
                            'name' => $baseName,
                            'region' => $defaultRegion,
                            'location' => $location ?: $defaultRegion,
                            'source_portal' => $this->portalKey(),
                            'category' => 'Publik',
                            'stream_url' => trim($url),
                            'stream_type' => null,
                            'latitude' => $lat,
                            'longitude' => $lng,
                            'status' => 'Online',
                        ];
                    }
                }
            }

            if ($items === []) {
                return ['items' => [], 'error' => 'Tidak ditemukan feed kamera dari trafik.live.'];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:trafik.live] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi trafik.live: {$e->getMessage()}"];
        }
    }
}
