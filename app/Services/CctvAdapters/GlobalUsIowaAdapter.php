<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalUsIowaAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://services.arcgis.com/8lRhdTsQyJpO52F1/arcgis/rest/services/Traffic_Cameras_View/FeatureServer/0/query?where=1%3D1&outFields=device_id,Desc_,ImageURL,VideoURL,latitude,longitude,REGION,Route&f=json';

    public function portalKey(): string
    {
        return 'us.iowa';
    }

    public function portalName(): string
    {
        return 'USA Iowa DOT (HLS Live)';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(10)
                ->timeout(25)
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal us.iowa merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $features = is_array($json) ? ($json['features'] ?? []) : [];
            if (! is_array($features) || $features === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari Iowa DOT.'];
            }

            $items = [];
            $seen = [];
            foreach ($features as $feature) {
                if (! is_array($feature)) {
                    continue;
                }

                $attrs = $feature['attributes'] ?? [];
                $name = trim((string) ($attrs['Desc_'] ?? ''));
                $videoUrl = trim((string) ($attrs['VideoURL'] ?? ''));
                $imageUrl = trim((string) ($attrs['ImageURL'] ?? ''));
                $regionName = trim((string) ($attrs['REGION'] ?? 'Iowa'));
                $lat = $attrs['latitude'] ?? null;
                $lng = $attrs['longitude'] ?? null;

                $streamUrl = str_starts_with(strtolower($videoUrl), 'http') ? $videoUrl : $imageUrl;
                $streamType = str_starts_with(strtolower($videoUrl), 'http') ? 'HLS' : 'MJPEG';

                if ($name === '' || $streamUrl === '' || isset($seen[$streamUrl])) {
                    continue;
                }
                $seen[$streamUrl] = true;

                $items[] = [
                    'name' => $name,
                    'region' => 'Amerika Serikat (Iowa)',
                    'location' => "{$regionName}, Iowa, USA",
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => $streamType,
                    'latitude' => is_numeric($lat) ? (float) $lat : null,
                    'longitude' => is_numeric($lng) ? (float) $lng : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:us.iowa] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi us.iowa: {$e->getMessage()}"];
        }
    }
}
