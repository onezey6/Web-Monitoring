<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class MagelangKotaAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://cctv.magelangkota.go.id/';

    public function portalKey(): string
    {
        return 'magelang.kota';
    }

    public function portalName(): string
    {
        return 'Diskominfo Kota Magelang';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(8)
                ->timeout(20)
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal magelang.kota merespons HTTP {$response->status()}.",
                ];
            }

            $decoded = html_entity_decode($response->body(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $items = [];
            $seen = [];

            if (preg_match_all('/"name"\s*:\s*"([^"]+)"\s*,\s*"hls_link"\s*:\s*"(https?:\\\\\/\\\\\/[^"]+\.m3u8)"/i', $decoded, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $name = trim(stripslashes($m[1]));
                    $url = trim(str_replace('\\/', '/', $m[2]));
                    if ($name === '' || $url === '' || isset($seen[$url])) {
                        continue;
                    }
                    $seen[$url] = true;

                    $items[] = [
                        'name' => $name,
                        'region' => 'Kota Magelang',
                        'location' => "{$name}, Kota Magelang (Diskominfo)",
                        'source_portal' => $this->portalKey(),
                        'category' => 'Publik',
                        'stream_url' => $url,
                        'stream_type' => 'HLS',
                        'latitude' => null,
                        'longitude' => null,
                        'status' => 'Online',
                    ];
                }
            }

            if ($items === []) {
                return ['items' => [], 'error' => 'Tidak ditemukan stream HLS di cctv.magelangkota.go.id.'];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:magelang.kota] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi magelang.kota: {$e->getMessage()}"];
        }
    }
}
