<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class PelindungBandungAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'pelindung.bandung';
    }

    public function portalName(): string
    {
        return 'Pelindung Kota Bandung';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(10)
                ->timeout(20)
                ->withOptions([
                    'verify' => false,
                    'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
                ])
                ->get('https://pelindung.bandung.go.id:8443/api/cek');

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal pelindung.bandung merespons HTTP {$response->status()}.",
                ];
            }

            $rows = $response->json();
            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari API pelindung.bandung.'];
            }

            $items = [];
            foreach ($rows as $row) {
                if (! is_array($row) || empty($row['stream_cctv']) || empty($row['cctv_name'])) {
                    continue;
                }

                $streamUrl = trim((string) $row['stream_cctv']);
                $name = trim((string) $row['cctv_name']);
                $dinas = trim((string) ($row['dinas'] ?? 'DISKOMINFO'));
                $latRaw = trim((string) ($row['lat'] ?? ''));
                $lngRaw = trim((string) ($row['lng'] ?? ''));

                $items[] = [
                    'name' => $name,
                    'region' => 'Kota Bandung',
                    'location' => $dinas !== '' ? "Kota Bandung ({$dinas})" : 'Kota Bandung',
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => 'HLS',
                    'latitude' => is_numeric($latRaw) ? (float) $latRaw : null,
                    'longitude' => is_numeric($lngRaw) ? (float) $lngRaw : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:pelindung.bandung] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi pelindung.bandung: {$e->getMessage()}"];
        }
    }
}
