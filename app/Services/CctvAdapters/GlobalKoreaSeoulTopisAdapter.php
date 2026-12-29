<?php

namespace App\Services\CctvAdapters;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalKoreaSeoulTopisAdapter extends AbstractPortalAdapter
{
    private const LIST_ENDPOINT = 'https://topis.seoul.go.kr/map/cctv/selectCctvList.do';

    private const INFO_ENDPOINT = 'https://topis.seoul.go.kr/map/selectCctvInfo.do';

    private const MAX_CAMERAS = 160;

    public function portalKey(): string
    {
        return 'kr.seoul.topis';
    }

    public function portalName(): string
    {
        return 'Korea Selatan — Seoul TOPIS (HLS Live)';
    }

    public function fetchFeeds(): array
    {
        try {
            $listResp = Http::connectTimeout(10)
                ->timeout(20)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                    'X-Requested-With' => 'XMLHttpRequest',
                ])
                ->withOptions(['verify' => false])
                ->post(self::LIST_ENDPOINT);

            if (! $listResp->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal kr.seoul.topis merespons HTTP {$listResp->status()}.",
                ];
            }

            $listJson = $listResp->json();
            $rows = is_array($listJson) ? ($listJson['rows'] ?? []) : [];
            if (! is_array($rows) || $rows === []) {
                return ['items' => [], 'error' => 'Daftar kamera Seoul TOPIS kosong.'];
            }

            $total = count($rows);
            $step = $total > self::MAX_CAMERAS ? ($total / self::MAX_CAMERAS) : 1.0;
            $selected = [];
            for ($idx = 0.0; (int) floor($idx) < $total; $idx += $step) {
                $row = $rows[(int) floor($idx)] ?? null;
                if (is_array($row) && ! empty($row['camId'])) {
                    $selected[(string) $row['camId']] = $row;
                }
            }

            $items = [];
            $seen = [];

            foreach (array_chunk($selected, 20, true) as $batch) {
                $responses = Http::pool(function (Pool $pool) use ($batch): void {
                    foreach ($batch as $camId => $row) {
                        $pool->as((string) $camId)
                            ->asForm()
                            ->connectTimeout(6)
                            ->timeout(12)
                            ->withHeaders([
                                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
                                'X-Requested-With' => 'XMLHttpRequest',
                            ])
                            ->withOptions(['verify' => false])
                            ->post(self::INFO_ENDPOINT, [
                                'camId' => (string) $camId,
                                'cctvSourceCd' => 'HP',
                            ]);
                    }
                });

                foreach ($batch as $camId => $row) {
                    $resp = $responses[(string) $camId] ?? null;
                    if (! $resp instanceof Response || ! $resp->successful()) {
                        continue;
                    }

                    $detail = $resp->json();
                    $info = is_array($detail) ? ($detail['rows'][0] ?? null) : null;
                    if (! is_array($info)) {
                        continue;
                    }

                    $hlsUrl = trim((string) ($info['hlsUrl'] ?? $info['hlsUrlOri'] ?? ''));
                    if ($hlsUrl === '' || ! str_starts_with(strtolower($hlsUrl), 'http') || isset($seen[$hlsUrl])) {
                        continue;
                    }
                    $seen[$hlsUrl] = true;

                    $rawName = trim((string) ($info['cctvName'] ?? $row['camName'] ?? "Seoul Cam #{$camId}"));
                    $roadNm = trim((string) ($info['roadNm'] ?? ''));
                    $lat = $info['axY'] ?? $row['lat'] ?? null;
                    $lng = $info['axX'] ?? $row['lng'] ?? null;

                    $location = $roadNm !== '' ? "{$roadNm}, Seoul, Korea Selatan (TOPIS)" : 'Seoul, Korea Selatan (TOPIS)';

                    $items[] = [
                        'name' => "Seoul · {$rawName}",
                        'region' => 'Korea Selatan',
                        'location' => $location,
                        'source_portal' => $this->portalKey(),
                        'category' => 'Publik',
                        'stream_url' => $hlsUrl,
                        'stream_type' => 'HLS',
                        'latitude' => is_numeric($lat) ? (float) $lat : null,
                        'longitude' => is_numeric($lng) ? (float) $lng : null,
                        'status' => 'Online',
                    ];
                }
            }

            if ($items === []) {
                return ['items' => [], 'error' => 'Gagal mengambil stream HLS dari Seoul TOPIS.'];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:kr.seoul.topis] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi kr.seoul.topis: {$e->getMessage()}"];
        }
    }
}
