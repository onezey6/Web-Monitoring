<?php

namespace App\Services\CctvAdapters;

class GenericAdapter extends AbstractPortalAdapter
{
    public function portalKey(): string
    {
        return 'BulkImport';
    }

    public function portalName(): string
    {
        return 'Import Cepat / Generic';
    }

    public function fetchFeeds(): array
    {
        return ['items' => [], 'error' => null];
    }

    /**
     * Parse raw JSON array, M3U playlist, or bulk URL lines submitted by Admin.
     *
     * @return array<int, array<string, mixed>>
     */
    public function parseBulkPayload(
        string $rawInput,
        string $defaultCategory = 'Publik',
        string $defaultPortal = 'Manual',
        ?string $defaultRegion = null,
        bool $useProxy = false
    ): array {
        $trimmed = trim($rawInput);
        if ($trimmed === '') {
            return [];
        }

        // 1. Try JSON array or object
        if (str_starts_with($trimmed, '[') || str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded)) {
                $rows = isset($decoded[0]) ? $decoded : ($decoded['data'] ?? $decoded['cameras'] ?? [$decoded]);
                $items = [];
                foreach ($rows as $idx => $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $url = $row['stream_url'] ?? $row['url'] ?? $row['hls'] ?? $row['src'] ?? null;
                    if (! is_string($url) || trim($url) === '') {
                        continue;
                    }
                    $name = trim((string) ($row['name'] ?? $row['nama'] ?? $row['title'] ?? "Kamera Import #" . ($idx + 1)));
                    $items[] = [
                        'name' => $name,
                        'category' => ($row['category'] ?? $defaultCategory) === 'Kantor' ? 'Kantor' : 'Publik',
                        'region' => $row['region'] ?? $defaultRegion,
                        'location' => (string) ($row['location'] ?? $row['lokasi'] ?? $defaultRegion ?? $name),
                        'source_portal' => (string) ($row['source_portal'] ?? $defaultPortal),
                        'stream_url' => trim($url),
                        'stream_type' => $row['stream_type'] ?? null,
                        'latitude' => $row['latitude'] ?? $row['lat'] ?? null,
                        'longitude' => $row['longitude'] ?? $row['lng'] ?? null,
                        'use_proxy' => (bool) ($row['use_proxy'] ?? $useProxy),
                    ];
                }

                return $items;
            }
        }

        // 2. Line-by-line (supports `Name | URL | Region` or plain URLs or #EXTINF M3U)
        $lines = preg_split('/\r\n|\r|\n/', $trimmed) ?: [];
        $items = [];
        $pendingExtinfName = null;
        $counter = 1;

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line === '#EXTM3U') {
                continue;
            }

            if (str_starts_with($line, '#EXTINF:')) {
                $parts = explode(',', $line, 2);
                $pendingExtinfName = isset($parts[1]) ? trim($parts[1]) : null;
                continue;
            }

            if (str_starts_with($line, '#')) {
                continue;
            }

            if (str_contains($line, '|')) {
                $cols = array_map('trim', explode('|', $line));
                $name = $cols[0] !== '' ? $cols[0] : "Kamera #{$counter}";
                $url = $cols[1] ?? '';
                $region = $cols[2] ?? $defaultRegion;
            } else {
                $url = $line;
                $name = $pendingExtinfName ?: "Kamera Import #{$counter}";
                $region = $defaultRegion;
            }

            $pendingExtinfName = null;

            if ($url === '') {
                continue;
            }

            $items[] = [
                'name' => $name,
                'category' => $defaultCategory,
                'region' => $region,
                'location' => $region ?: $name,
                'source_portal' => $defaultPortal,
                'stream_url' => $url,
                'stream_type' => null,
                'use_proxy' => $useProxy,
            ];
            $counter++;
        }

        return $items;
    }
}
