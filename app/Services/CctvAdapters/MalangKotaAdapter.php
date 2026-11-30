<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class MalangKotaAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'malangkota';
    }

    public function portalName(): string
    {
        return 'CCTV Kota Malang';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->asMultipart()
                ->post('https://cctv.malangkota.go.id/api/v2/get-cameras', [
                    ['name' => 'm_kecamatan_id', 'contents' => ''],
                ]);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal malangkota merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $rows = is_array($json) ? ($json['msg_detail']['list_data'] ?? []) : [];
            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari API malangkota.'];
            }

            $items = [];
            foreach ($rows as $row) {
                if (! is_array($row) || empty($row['stream_id']) || empty($row['name'])) {
                    continue;
                }

                $streamId = trim((string) $row['stream_id']);
                $statusVal = strtolower((string) ($row['status'] ?? '1'));
                $isOffline = $statusVal === '0' || $statusVal === 'offline' || $statusVal === 'false';

                $items[] = [
                    'name' => trim((string) $row['name']),
                    'region' => 'Kota Malang',
                    'location' => trim((string) ($row['address'] ?? $row['nama_kecamatan'] ?? 'Kota Malang')),
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => "https://cctv.malangkota.go.id/cctv-stream/streams/{$streamId}.m3u8",
                    'stream_type' => 'HLS',
                    'latitude' => is_numeric($row['latitude'] ?? null) ? (float) $row['latitude'] : null,
                    'longitude' => is_numeric($row['longitude'] ?? null) ? (float) $row['longitude'] : null,
                    'status' => $isOffline ? 'Offline' : 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:malangkota] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi malangkota: {$e->getMessage()}"];
        }
    }
}
