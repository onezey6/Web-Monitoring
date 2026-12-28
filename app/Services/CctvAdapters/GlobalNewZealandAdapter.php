<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalNewZealandAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://trafficnz.info/service/traffic/rest/4/cameras/all';

    public function portalKey(): string
    {
        return 'nz.nzta';
    }

    public function portalName(): string
    {
        return 'New Zealand Transport Agency (NZTA)';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = Http::connectTimeout(10)
                ->timeout(25)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    'Accept' => 'application/xml, text/xml',
                ])
                ->withOptions(['verify' => false])
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal nz.nzta merespons HTTP {$response->status()}.",
                ];
            }

            $body = ltrim($response->body(), "\xEF\xBB\xBF \t\r\n");
            $xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_RECOVER);
            if ($xml === false || ! isset($xml->camera)) {
                return ['items' => [], 'error' => 'Gagal membaca XML kamera dari NZTA.'];
            }

            $items = [];
            foreach ($xml->camera as $cam) {
                $offline = strtolower(trim((string) ($cam->offline ?? 'false'))) === 'true';
                $maint = strtolower(trim((string) ($cam->underMaintenance ?? 'false'))) === 'true';
                $imgPath = trim((string) ($cam->imageUrl ?? ''));
                $name = trim((string) ($cam->name ?? ''));
                $desc = trim((string) ($cam->description ?? ''));
                $nzRegion = trim((string) ($cam->region->name ?? ''));
                $lat = trim((string) ($cam->latitude ?? ''));
                $lng = trim((string) ($cam->longitude ?? ''));

                if ($imgPath === '' || ($name === '' && $desc === '')) {
                    continue;
                }

                $streamUrl = str_starts_with($imgPath, 'http')
                    ? $imgPath
                    : 'https://trafficnz.info/'.ltrim($imgPath, '/');

                $displayName = $name !== '' ? $name : $desc;
                $location = trim(($nzRegion !== '' ? "{$nzRegion}, New Zealand" : 'New Zealand').($desc !== '' ? " — {$desc}" : ''));

                $items[] = [
                    'name' => $displayName,
                    'region' => 'Selandia Baru',
                    'location' => $location,
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => 'MJPEG',
                    'latitude' => is_numeric($lat) ? (float) $lat : null,
                    'longitude' => is_numeric($lng) ? (float) $lng : null,
                    'status' => ($offline || $maint) ? 'Offline' : 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:nz.nzta] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi nz.nzta: {$e->getMessage()}"];
        }
    }
}
