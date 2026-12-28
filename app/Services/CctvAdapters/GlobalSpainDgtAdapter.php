<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalSpainDgtAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://nap.dgt.es/datex2/v3/dgt/DevicePublication/camaras_datex2_v36.xml';

    public function portalKey(): string
    {
        return 'es.dgt';
    }

    public function portalName(): string
    {
        return 'Spanyol DGT (Dirección General de Tráfico)';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = Http::connectTimeout(10)
                ->timeout(30)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; MonitorBos/1.0)',
                    'Accept' => 'application/xml, text/xml',
                ])
                ->withOptions(['verify' => false])
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal es.dgt merespons HTTP {$response->status()}.",
                ];
            }

            $body = $response->body();
            if ($body === '' || ! str_contains($body, 'deviceUrl')) {
                return ['items' => [], 'error' => 'Tidak ada data kamera valid dari DGT Spanyol.'];
            }

            $items = [];
            $seen = [];

            if (preg_match_all('/<ns2:device\b[^>]*id="([^"]+)"[^>]*>(.*?)<\/ns2:device>/s', $body, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $id = trim($m[1]);
                    $chunk = $m[2];

                    if (! preg_match('/<fse:deviceUrl>([^<]+)<\/fse:deviceUrl>/', $chunk, $urlM)) {
                        continue;
                    }
                    $url = trim($urlM[1]);
                    if ($url === '' || isset($seen[$url]) || ! str_starts_with(strtolower($url), 'http')) {
                        continue;
                    }
                    $seen[$url] = true;

                    $road = preg_match('/<loc:roadName>([^<]+)<\/loc:roadName>/', $chunk, $rM) ? trim($rM[1]) : '';
                    $dest = preg_match('/<loc:roadDestination>([^<]+)<\/loc:roadDestination>/', $chunk, $dM) ? trim($dM[1]) : '';
                    $prov = preg_match('/<lse:province>([^<]+)<\/lse:province>/', $chunk, $pM) ? trim($pM[1]) : '';
                    $km = preg_match('/<lse:kilometerPoint>([^<]+)<\/lse:kilometerPoint>/', $chunk, $kM) ? trim($kM[1]) : '';
                    $lat = preg_match('/<loc:latitude>([^<]+)<\/loc:latitude>/', $chunk, $latM) ? trim($latM[1]) : '';
                    $lng = preg_match('/<loc:longitude>([^<]+)<\/loc:longitude>/', $chunk, $lngM) ? trim($lngM[1]) : '';

                    $titleParts = array_filter([
                        $road !== '' ? $road : null,
                        $km !== '' ? "KM {$km}" : null,
                        $dest !== '' ? "→ {$dest}" : ($prov !== '' ? $prov : null),
                    ]);
                    $name = $titleParts !== [] ? implode(' ', $titleParts) : "DGT Spanyol #{$id}";
                    $locParts = array_filter([$prov !== '' ? ucwords(strtolower($prov)) : null, 'Spanyol']);

                    $items[] = [
                        'name' => $name,
                        'region' => 'Spanyol',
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
            }

            if ($items === []) {
                return ['items' => [], 'error' => 'Gagal mengekstrak kamera dari XML DGT Spanyol.'];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:es.dgt] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi es.dgt: {$e->getMessage()}"];
        }
    }
}
