<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalCanada511Adapter extends AbstractPortalAdapter
{
    /** @var array<string, array{base: string, province: string}> */
    private const PROVINCES = [
        'ON' => ['base' => 'https://511on.ca', 'province' => 'Ontario'],
        'AB' => ['base' => 'https://511.alberta.ca', 'province' => 'Alberta'],
        'NB' => ['base' => 'https://511.gnb.ca', 'province' => 'New Brunswick'],
        'NS' => ['base' => 'https://511.novascotia.ca', 'province' => 'Nova Scotia'],
        'SK' => ['base' => 'https://hotline.gov.sk.ca', 'province' => 'Saskatchewan'],
        'NL' => ['base' => 'https://511nl.ca', 'province' => 'Newfoundland'],
        'MB' => ['base' => 'https://www.manitoba511.ca', 'province' => 'Manitoba'],
    ];

    public function portalKey(): string
    {
        return 'ca.511';
    }

    public function portalName(): string
    {
        return 'Kanada 511 (7 Provinsi)';
    }

    public function fetchFeeds(): array
    {
        $items = [];
        $errors = [];

        foreach (self::PROVINCES as $code => $meta) {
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
                if (! is_array($rows)) {
                    continue;
                }

                foreach ($rows as $row) {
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
                        'name' => $title !== '' ? $title : "511 {$meta['province']} Cam #{$id}",
                        'region' => 'Kanada',
                        'location' => "{$meta['province']}, Kanada",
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
                Log::warning("[CCTV Sync:ca.511:{$code}] {$e->getMessage()}");
            }
        }

        if ($items === []) {
            return ['items' => [], 'error' => 'Gagal mengambil kamera Kanada 511: '.implode('; ', $errors)];
        }

        return ['items' => $items, 'error' => null];
    }
}
