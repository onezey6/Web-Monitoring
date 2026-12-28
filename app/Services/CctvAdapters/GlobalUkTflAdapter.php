<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalUkTflAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://api.tfl.gov.uk/Place/Type/JamCam';

    public function portalKey(): string
    {
        return 'uk.tfl';
    }

    public function portalName(): string
    {
        return 'London TfL JamCam (UK)';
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
                    'error' => "Portal uk.tfl merespons HTTP {$response->status()}.",
                ];
            }

            $places = $response->json();
            if (! is_array($places) || $places === []) {
                return ['items' => [], 'error' => 'Tidak ada data JamCam dari TfL London.'];
            }

            $items = [];
            foreach ($places as $place) {
                if (! is_array($place)) {
                    continue;
                }

                $name = trim((string) ($place['commonName'] ?? ''));
                $props = [];
                foreach (($place['additionalProperties'] ?? []) as $prop) {
                    if (is_array($prop) && isset($prop['key'])) {
                        $props[$prop['key']] = (string) ($prop['value'] ?? '');
                    }
                }

                $available = strtolower($props['available'] ?? 'true') === 'true';
                $videoUrl = trim($props['videoUrl'] ?? '');
                $imageUrl = trim($props['imageUrl'] ?? '');
                $view = trim($props['view'] ?? '');
                $streamUrl = $videoUrl !== '' ? $videoUrl : $imageUrl;

                if ($name === '' || $streamUrl === '') {
                    continue;
                }

                $items[] = [
                    'name' => $name,
                    'region' => 'Inggris (London)',
                    'location' => $view !== '' ? "London, UK ({$view})" : 'London, UK',
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => $videoUrl !== '' ? 'MP4' : 'MJPEG',
                    'latitude' => isset($place['lat']) && is_numeric($place['lat']) ? (float) $place['lat'] : null,
                    'longitude' => isset($place['lon']) && is_numeric($place['lon']) ? (float) $place['lon'] : null,
                    'status' => $available ? 'Online' : 'Offline',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:uk.tfl] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi uk.tfl: {$e->getMessage()}"];
        }
    }
}
