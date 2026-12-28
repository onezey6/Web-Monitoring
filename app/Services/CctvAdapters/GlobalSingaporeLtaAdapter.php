<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalSingaporeLtaAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://api.data.gov.sg/v1/transport/traffic-images';

    public function portalKey(): string
    {
        return 'sg.lta';
    }

    public function portalName(): string
    {
        return 'Singapore LTA Traffic (data.gov.sg)';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(8)
                ->timeout(15)
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal sg.lta merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $cameras = $json['items'][0]['cameras'] ?? [];
            if (! is_array($cameras) || $cameras === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari data.gov.sg.'];
            }

            $items = [];
            foreach ($cameras as $cam) {
                if (! is_array($cam)) {
                    continue;
                }

                $camId = trim((string) ($cam['camera_id'] ?? ''));
                $image = trim((string) ($cam['image'] ?? ''));
                $loc = $cam['location'] ?? [];

                if ($camId === '' || $image === '') {
                    continue;
                }

                $items[] = [
                    'name' => "Singapore Expressway Cam {$camId}",
                    'region' => 'Singapura',
                    'location' => "Singapore LTA #{$camId}",
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $image,
                    'stream_type' => 'MJPEG',
                    'latitude' => isset($loc['latitude']) && is_numeric($loc['latitude']) ? (float) $loc['latitude'] : null,
                    'longitude' => isset($loc['longitude']) && is_numeric($loc['longitude']) ? (float) $loc['longitude'] : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:sg.lta] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi sg.lta: {$e->getMessage()}"];
        }
    }
}
