<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class SurakartaKotaAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://ccroom-dishub.surakarta.go.id/api/cctv';

    public function portalKey(): string
    {
        return 'surakarta.dishub';
    }

    public function portalName(): string
    {
        return 'CCRoom Dishub Surakarta (Solo)';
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
                    'error' => "Portal surakarta.dishub merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $rows = is_array($json) ? ($json['data'] ?? []) : [];
            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari Dishub Surakarta.'];
            }

            $items = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $name = trim((string) ($row['nama'] ?? ''));
                $streamUrl = trim((string) ($row['stream_url'] ?? ''));
                $lat = $row['latitude'] ?? null;
                $lng = $row['longitude'] ?? null;

                if ($name === '' || $streamUrl === '') {
                    continue;
                }

                $items[] = [
                    'name' => $name,
                    'region' => 'Kota Surakarta',
                    'location' => "{$name}, Kota Surakarta (Dishub Solo)",
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => 'MJPEG',
                    'latitude' => is_numeric($lat) ? (float) $lat : null,
                    'longitude' => is_numeric($lng) ? (float) $lng : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:surakarta.dishub] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi surakarta.dishub: {$e->getMessage()}"];
        }
    }
}
