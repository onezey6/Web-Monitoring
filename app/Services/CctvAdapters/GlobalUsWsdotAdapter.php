<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalUsWsdotAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://data.wsdot.wa.gov/travelcenter/cameras.json';

    public function portalKey(): string
    {
        return 'us.wsdot';
    }

    public function portalName(): string
    {
        return 'USA Washington DOT (WSDOT)';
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
                    'error' => "Portal us.wsdot merespons HTTP {$response->status()}.",
                ];
            }

            $raw = ltrim($response->body(), "\xEF\xBB\xBF");
            $json = json_decode($raw, true, 512, JSON_INVALID_UTF8_IGNORE);
            $features = is_array($json) ? ($json['features'] ?? []) : [];

            if (! is_array($features) || $features === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari WSDOT USA.'];
            }

            $items = [];
            foreach ($features as $feature) {
                if (! is_array($feature)) {
                    continue;
                }

                $attrs = $feature['attributes'] ?? [];
                $geom = $feature['geometry'] ?? [];
                $imageUrl = trim((string) ($attrs['ImageURL'] ?? ''));
                $title = trim((string) ($attrs['CameraTitle'] ?? ''));

                if ($imageUrl === '' || $title === '' || ! str_starts_with(strtolower($imageUrl), 'http')) {
                    continue;
                }

                $lat = null;
                $lng = null;
                if (isset($geom['x'], $geom['y']) && is_numeric($geom['x']) && is_numeric($geom['y'])) {
                    [$lat, $lng] = $this->webMercatorToWgs84((float) $geom['x'], (float) $geom['y']);
                }

                $dir = trim((string) ($attrs['CompassDirection'] ?? ''));
                $location = $dir !== '' ? "Washington, USA ({$dir})" : 'Washington, USA';

                $items[] = [
                    'name' => $title,
                    'region' => 'Amerika Serikat (Washington)',
                    'location' => $location,
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $imageUrl,
                    'stream_type' => 'MJPEG',
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:us.wsdot] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi us.wsdot: {$e->getMessage()}"];
        }
    }

    /**
     * Convert EPSG:3857 Web Mercator meters into WGS84 [lat, lng].
     *
     * @return array{0: float, 1: float}
     */
    private function webMercatorToWgs84(float $x, float $y): array
    {
        $lng = ($x / 20037508.34) * 180.0;
        $lat = ($y / 20037508.34) * 180.0;
        $lat = (180.0 / M_PI) * (2.0 * atan(exp($lat * M_PI / 180.0)) - M_PI / 2.0);

        return [round($lat, 6), round($lng, 6)];
    }
}
