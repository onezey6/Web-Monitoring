<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalUs511Adapter extends AbstractPortalAdapter
{
    private const MAX_PER_STATE = 600;

    /** @var array<string, array{base: string, state: string, region: string}> */
    private const STATES = [
        'FL' => ['base' => 'https://fl511.com', 'state' => 'Florida', 'region' => 'Amerika Serikat (Florida)'],
        'GA' => ['base' => 'https://511ga.org', 'state' => 'Georgia', 'region' => 'Amerika Serikat (Georgia)'],
        'PA' => ['base' => 'https://www.511pa.com', 'state' => 'Pennsylvania', 'region' => 'Amerika Serikat (Pennsylvania)'],
        'NV' => ['base' => 'https://www.nvroads.com', 'state' => 'Nevada', 'region' => 'Amerika Serikat (Nevada)'],
        'AZ' => ['base' => 'https://az511.com', 'state' => 'Arizona', 'region' => 'Amerika Serikat (Arizona)'],
        'ID' => ['base' => 'https://511.idaho.gov', 'state' => 'Idaho', 'region' => 'Amerika Serikat (Idaho)'],
        'CT' => ['base' => 'https://ctroads.org', 'state' => 'Connecticut', 'region' => 'Amerika Serikat (Connecticut)'],
        'LA' => ['base' => 'https://www.511la.org', 'state' => 'Louisiana', 'region' => 'Amerika Serikat (Louisiana)'],
        'AK' => ['base' => 'https://511.alaska.gov', 'state' => 'Alaska', 'region' => 'Amerika Serikat (Alaska)'],
    ];

    public function portalKey(): string
    {
        return 'us.511';
    }

    public function portalName(): string
    {
        return 'USA 511 Multi-State (9 Negara Bagian)';
    }

    public function fetchFeeds(): array
    {
        $items = [];
        $errors = [];

        foreach (self::STATES as $code => $meta) {
            try {
                $response = $this->httpClient()
                    ->connectTimeout(8)
                    ->timeout(18)
                    ->get($meta['base'].'/map/mapIcons/Cameras');

                if (! $response->successful()) {
                    $errors[] = "{$code}: HTTP {$response->status()}";

                    continue;
                }

                $json = $response->json();
                $rows = is_array($json) ? ($json['item2'] ?? []) : [];
                if (! is_array($rows) || $rows === []) {
                    continue;
                }

                // Evenly stride very large states (e.g. FL 5,000+ / GA 4,300+) so map stays fast & geographically balanced
                $total = count($rows);
                $step = $total > self::MAX_PER_STATE ? ($total / self::MAX_PER_STATE) : 1.0;

                for ($idx = 0.0; (int) floor($idx) < $total; $idx += $step) {
                    $row = $rows[(int) floor($idx)] ?? null;
                    if (! is_array($row)) {
                        continue;
                    }

                    $id = trim((string) ($row['itemId'] ?? ''));
                    $loc = $row['location'] ?? [];
                    $title = trim((string) ($row['title'] ?? ''));

                    if ($id === '' || ! is_array($loc) || count($loc) < 2) {
                        continue;
                    }

                    $lat = is_numeric($loc[0]) ? (float) $loc[0] : null;
                    $lng = is_numeric($loc[1]) ? (float) $loc[1] : null;

                    $items[] = [
                        'name' => $title !== '' ? $title : "{$meta['state']} 511 Cam #{$id}",
                        'region' => $meta['region'],
                        'location' => "{$meta['state']}, USA",
                        'source_portal' => $this->portalKey(),
                        'category' => 'Publik',
                        'stream_url' => $meta['base'].'/map/Cctv/'.rawurlencode($id),
                        'stream_type' => 'MJPEG',
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'status' => 'Online',
                    ];
                }
            } catch (Throwable $e) {
                $errors[] = "{$code}: {$e->getMessage()}";
                Log::warning("[CCTV Sync:us.511:{$code}] {$e->getMessage()}");
            }
        }

        if ($items === []) {
            return ['items' => [], 'error' => 'Gagal mengambil kamera USA 511: '.implode('; ', $errors)];
        }

        return ['items' => $items, 'error' => null];
    }
}
