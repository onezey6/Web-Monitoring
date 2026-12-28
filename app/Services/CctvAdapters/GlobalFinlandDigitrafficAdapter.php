<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalFinlandDigitrafficAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://tie.digitraffic.fi/api/weathercam/v1/stations';

    public function portalKey(): string
    {
        return 'fi.digitraffic';
    }

    public function portalName(): string
    {
        return 'Finlandia Fintraffic Digitraffic';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = Http::connectTimeout(10)
                ->timeout(25)
                ->withHeaders([
                    'User-Agent' => 'MonitorBos/1.0',
                    'Digitraffic-User' => 'MonitorBos/1.0',
                    'Accept' => 'application/json',
                    'Accept-Encoding' => 'gzip',
                ])
                ->withOptions(['verify' => false])
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal fi.digitraffic merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $features = is_array($json) ? ($json['features'] ?? []) : [];
            if (! is_array($features) || $features === []) {
                return ['items' => [], 'error' => 'Tidak ada stasiun kamera dari Fintraffic Finlandia.'];
            }

            $items = [];
            foreach ($features as $feature) {
                if (! is_array($feature)) {
                    continue;
                }

                $props = $feature['properties'] ?? [];
                $coords = $feature['geometry']['coordinates'] ?? [];
                $stationName = trim((string) ($props['name'] ?? ''));
                $presets = $props['presets'] ?? [];

                if (! is_array($presets) || $presets === []) {
                    continue;
                }

                $activePreset = null;
                foreach ($presets as $preset) {
                    if (is_array($preset) && ! empty($preset['id']) && ($preset['inCollection'] ?? true)) {
                        $activePreset = (string) $preset['id'];
                        break;
                    }
                }

                if ($activePreset === null) {
                    continue;
                }

                $lng = isset($coords[0]) && is_numeric($coords[0]) ? (float) $coords[0] : null;
                $lat = isset($coords[1]) && is_numeric($coords[1]) ? (float) $coords[1] : null;
                $cleanName = $stationName !== '' ? str_replace('_', ' ', $stationName) : "Finland Cam {$activePreset}";

                $items[] = [
                    'name' => $cleanName,
                    'region' => 'Finlandia',
                    'location' => "{$cleanName}, Finlandia",
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => "https://weathercam.digitraffic.fi/{$activePreset}.jpg",
                    'stream_type' => 'MJPEG',
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'status' => (($props['collectionStatus'] ?? 'GATHERING') === 'GATHERING') ? 'Online' : 'Offline',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:fi.digitraffic] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi fi.digitraffic: {$e->getMessage()}"];
        }
    }
}
