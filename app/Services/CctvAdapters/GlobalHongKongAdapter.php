<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalHongKongAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://static.data.gov.hk/td/traffic-snapshot-images/code/Traffic_Camera_Locations_En.xml';

    public function portalKey(): string
    {
        return 'hk.td';
    }

    public function portalName(): string
    {
        return 'Hong Kong Transport Dept';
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
                    'error' => "Portal hk.td merespons HTTP {$response->status()}.",
                ];
            }

            $xml = @simplexml_load_string($response->body());
            if ($xml === false || ! isset($xml->image)) {
                return ['items' => [], 'error' => 'Gagal membaca XML kamera dari Hong Kong Transport Dept.'];
            }

            $items = [];
            foreach ($xml->image as $node) {
                $url = trim((string) ($node->url ?? ''));
                $desc = trim((string) ($node->description ?? ''));
                $key = trim((string) ($node->key ?? ''));
                $hkRegion = trim((string) ($node->region ?? 'Hong Kong'));
                $district = trim((string) ($node->district ?? ''));
                $lat = trim((string) ($node->latitude ?? ''));
                $lng = trim((string) ($node->longitude ?? ''));

                if ($url === '' || $desc === '') {
                    continue;
                }

                $locParts = array_filter([$district, $hkRegion, 'Hong Kong']);

                $items[] = [
                    'name' => $desc !== '' ? $desc : "Hong Kong Cam {$key}",
                    'region' => 'Hong Kong',
                    'location' => implode(', ', $locParts),
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $url,
                    'stream_type' => 'MJPEG',
                    'latitude' => is_numeric($lat) ? (float) $lat : null,
                    'longitude' => is_numeric($lng) ? (float) $lng : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:hk.td] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi hk.td: {$e->getMessage()}"];
        }
    }
}
