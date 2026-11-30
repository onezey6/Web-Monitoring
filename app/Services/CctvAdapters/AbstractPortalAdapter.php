<?php

namespace App\Services\CctvAdapters;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

abstract class AbstractPortalAdapter implements CctvAdapterInterface
{
    protected function httpClient(): PendingRequest
    {
        return Http::connectTimeout(3)
            ->timeout((int) config('cctv.sync.timeout', 6))
            ->withHeaders([
                'User-Agent' => (string) config('cctv.sync.user_agent'),
                'Accept' => 'application/json, text/html, */*;q=0.8',
                'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
            ])
            ->withOptions(['verify' => false]);
    }

    /**
     * Attempt to fetch JSON from candidate endpoints, then fallback to HTML stream extraction.
     *
     * @param  array<int, string>  $jsonEndpoints
     * @return array{items: array<int, array<string, mixed>>, error: ?string}
     */
    protected function fetchFromEndpointsOrHtml(
        array $jsonEndpoints,
        string $htmlPageUrl,
        string $defaultRegion
    ): array {
        $items = [];

        foreach ($jsonEndpoints as $endpoint) {
            try {
                $response = $this->httpClient()->get($endpoint);
                if ($response->successful()) {
                    $json = $response->json();
                    if (is_array($json)) {
                        $extracted = $this->extractItemsFromJson($json, $defaultRegion);
                        if ($extracted !== []) {
                            return ['items' => $extracted, 'error' => null];
                        }
                    }
                }
            } catch (Throwable $e) {
                Log::warning("[CCTV Sync:{$this->portalKey()}] Endpoint {$endpoint} failed: {$e->getMessage()}");
            }
        }

        try {
            $response = $this->httpClient()->get($htmlPageUrl);
            if ($response->status() === 403 || $response->status() === 429 || $response->status() === 503) {
                $msg = "Portal {$this->portalKey()} memblokir akses otomatis (HTTP {$response->status()} / Anti-Bot). Gunakan Import Cepat JSON / Bulk URL.";
                Log::warning("[CCTV Sync:{$this->portalKey()}] {$msg}");

                return ['items' => [], 'error' => $msg];
            }

            if (! $response->successful()) {
                $msg = "Portal {$this->portalKey()} merespons HTTP {$response->status()}.";
                Log::warning("[CCTV Sync:{$this->portalKey()}] {$msg}");

                return ['items' => [], 'error' => $msg];
            }

            $items = $this->extractFeedsFromHtml($response->body(), $defaultRegion);
            if ($items === []) {
                return [
                    'items' => [],
                    'error' => "Tidak ditemukan feed stream langsung di {$this->portalKey()} (mungkin dirender via JS/SPA). Gunakan Import Cepat JSON / Bulk URL.",
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            $msg = "Gagal menghubungi {$this->portalKey()}: {$e->getMessage()}";
            Log::error("[CCTV Sync:{$this->portalKey()}] {$msg}");

            return ['items' => [], 'error' => $msg];
        }
    }

    /**
     * Extract camera feed objects from common JSON structures (data/cameras/cctv/items/root array).
     *
     * @param  array<mixed>  $json
     * @return array<int, array<string, mixed>>
     */
    protected function extractItemsFromJson(array $json, string $defaultRegion): array
    {
        $rows = $json['data'] ?? $json['cameras'] ?? $json['cctvs'] ?? $json['cctv'] ?? $json['items'] ?? $json['results'] ?? $json;
        if (! is_array($rows)) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $url = $row['stream_url']
                ?? $row['url']
                ?? $row['hls']
                ?? $row['hls_url']
                ?? $row['stream']
                ?? $row['link']
                ?? $row['embed_url']
                ?? $row['src']
                ?? null;

            $name = $row['name']
                ?? $row['nama']
                ?? $row['title']
                ?? $row['judul']
                ?? $row['lokasi']
                ?? $row['location']
                ?? null;

            if (! is_string($url) || trim($url) === '' || ! is_string($name) || trim($name) === '') {
                continue;
            }

            $items[] = [
                'name' => trim($name),
                'region' => (string) ($row['region'] ?? $row['wilayah'] ?? $row['kota'] ?? $defaultRegion),
                'location' => (string) ($row['location'] ?? $row['alamat'] ?? $row['lokasi'] ?? $name),
                'source_portal' => $this->portalKey(),
                'category' => 'Publik',
                'stream_url' => trim($url),
                'stream_type' => $row['stream_type'] ?? null,
                'latitude' => $row['latitude'] ?? $row['lat'] ?? null,
                'longitude' => $row['longitude'] ?? $row['lng'] ?? $row['lon'] ?? null,
                'use_proxy' => (bool) ($row['use_proxy'] ?? false),
            ];
        }

        return $items;
    }

    /**
     * Extract direct video stream URLs (.m3u8, .mjpg, video player iframes) from HTML/inline JSON only.
     * Never imports portal chrome/ads/sidebars.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function extractFeedsFromHtml(string $html, string $defaultRegion): array
    {
        $items = [];
        $seen = [];

        // 1. Direct .m3u8 URLs embedded in HTML/JS payloads
        if (preg_match_all('/https?:\/\/[^\s"\'<>\\\\]+\.m3u8(?:\?[^\s"\'<>\\\\]*)?/i', $html, $matches)) {
            foreach ($matches[0] as $idx => $url) {
                if (isset($seen[$url])) {
                    continue;
                }
                $seen[$url] = true;
                $items[] = [
                    'name' => "{$this->portalName()} Feed #" . ($idx + 1),
                    'region' => $defaultRegion,
                    'location' => $defaultRegion,
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $url,
                    'stream_type' => 'HLS',
                    'latitude' => null,
                    'longitude' => null,
                ];
            }
        }

        // 2. Direct video/player iframe embeds (excluding ads/analytics)
        if (preg_match_all('/<iframe\b[^>]*\bsrc\s*=\s*["\'](https?:\/\/[^"\']+)["\'][^>]*>/i', $html, $iframeMatches)) {
            foreach ($iframeMatches[1] as $idx => $src) {
                $lower = strtolower($src);
                if (
                    str_contains($lower, 'googletagmanager') ||
                    str_contains($lower, 'doubleclick') ||
                    str_contains($lower, 'facebook.com') ||
                    str_contains($lower, 'ads')
                ) {
                    continue;
                }
                if (isset($seen[$src])) {
                    continue;
                }
                $seen[$src] = true;
                $items[] = [
                    'name' => "{$this->portalName()} Player #" . ($idx + 1),
                    'region' => $defaultRegion,
                    'location' => $defaultRegion,
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $src,
                    'stream_type' => 'Embed',
                    'latitude' => null,
                    'longitude' => null,
                ];
            }
        }

        return $items;
    }
}
