<?php

namespace App\Services\CctvAdapters;

use Illuminate\Support\Facades\Log;
use Throwable;

class BogorKotaAdapter extends AbstractPortalAdapter
{
    private const ENDPOINT = 'https://bsw.kotabogor.go.id/api/cctv';

    public function portalKey(): string
    {
        return 'bogor.kota';
    }

    public function portalName(): string
    {
        return 'Dishub Kota Bogor (BSW)';
    }

    public function fetchFeeds(): array
    {
        try {
            $response = $this->httpClient()
                ->connectTimeout(12)
                ->timeout(45)
                ->retry(2, 1500, throw: false)
                ->get(self::ENDPOINT);

            if (! $response->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal bogor.kota merespons HTTP {$response->status()}.",
                ];
            }

            $json = $response->json();
            $rows = is_array($json) ? ($json['data'] ?? []) : [];
            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Tidak ada data kamera dari BSW Kota Bogor.'];
            }

            $items = [];
            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                if (strtolower(trim((string) ($row['status'] ?? ''))) !== 'publish') {
                    continue;
                }

                $name = trim((string) ($row['nama_cctv'] ?? ''));
                $embed = trim((string) ($row['embed'] ?? $row['embed_html'] ?? ''));
                $img = trim((string) ($row['url_gambar'] ?? ''));
                $lokasi = trim((string) ($row['lokasi'] ?? 'Kota Bogor'));
                $owner = trim((string) ($row['pemilik_cctv'] ?? 'Dishub Kota Bogor'));
                $latRaw = trim((string) ($row['lat'] ?? ''));
                $lngRaw = trim((string) ($row['lng'] ?? ''));

                if ($name === '') {
                    continue;
                }

                // Prefer direct Restreamer HLS (.m3u8) derived from memfs UUID snapshot URL
                $streamUrl = '';
                $streamType = 'HLS';
                if ($img !== '' && preg_match('/^(https?:\/\/[^\/]+\/memfs\/[a-zA-Z0-9\-]+)\.jpg$/i', $img, $m)) {
                    $streamUrl = $m[1] . '.m3u8';
                    $streamType = 'HLS';
                } elseif ($embed !== '' && str_starts_with(strtolower($embed), 'http')) {
                    $streamUrl = $embed;
                    $streamType = 'Embed';
                }

                if ($streamUrl === '') {
                    continue;
                }

                $items[] = [
                    'name' => $name,
                    'region' => 'Kota Bogor',
                    'location' => trim("{$lokasi} ({$owner})"),
                    'source_portal' => $this->portalKey(),
                    'category' => 'Publik',
                    'stream_url' => $streamUrl,
                    'stream_type' => $streamType,
                    'latitude' => is_numeric($latRaw) ? (float) $latRaw : null,
                    'longitude' => is_numeric($lngRaw) ? (float) $lngRaw : null,
                    'status' => 'Online',
                ];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:bogor.kota] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi bogor.kota: {$e->getMessage()}"];
        }
    }
}
