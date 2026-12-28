<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalIcelandAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://gagnaveita.vegagerdin.is/api/vefmyndavelar2014_1';

    public function portalKey(): string
    {
        return 'is.vegagerdin';
    }

    public function portalName(): string
    {
        return 'Islandia Vegagerðin Road Cams';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(12)
                ->timeout(25)
                ->retry(2, 1200, throw: false)
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal is.vegagerdin merespons HTTP {$response->status()}.",
                ];
            }

            $raw = $response->body();
            $utf8 = mb_convert_encoding($raw, 'UTF-8', 'UTF-8, ISO-8859-1');
            $rows = json_decode(ltrim($utf8, "\xEF\xBB\xBF"), true, 512, JSON_INVALID_UTF8_IGNORE);

            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari Vegagerðin Islandia.'];
            }

            $items = [];
            $seen = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $url = trim((string) ($row['Slod'] ?? ''));
                $camName = trim((string) ($row['Myndavel'] ?? ''));
                $desc = trim((string) ($row['Skyring'] ?? ''));
                $road = trim((string) ($row['Vegheiti'] ?? ''));
                $lat = $row['Breidd'] ?? null;
                $lng = $row['Lengd'] ?? null;

                if ($url === '' || isset($seen[$url]) || ! str_starts_with(strtolower($url), 'http')) {
                    continue;
                }
                $seen[$url] = true;

                $name = $desc !== '' ? $desc : ($camName !== '' ? $camName : 'Iceland Road Cam');
                $location = $road !== '' ? "{$road}, Islandia" : 'Islandia';

                $items[] = [
                    'name' => $name,
                    'region' => 'Islandia',
                    'location' => $location,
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
            Log::error("[CCTV Sync:is.vegagerdin] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi is.vegagerdin: {$e->getMessage()}"];
        }
    }
}
