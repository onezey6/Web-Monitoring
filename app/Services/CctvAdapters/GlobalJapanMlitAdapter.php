<?php

namespace App\Services\CctvAdapters;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalJapanMlitAdapter extends AbstractPortalAdapter
{
    private const PREF_ENDPOINT = 'https://www.river.go.jp/kawabou/file/files/map/pref/prefarea.json';

    private const SCAM_BASE = 'https://www.river.go.jp/kawabou/file/gjson/scam/';

    private const MAX_PER_PREF = 55;

    /** @var array<string, string> */
    private const PREF_ROMAJI = [
        '北海道' => 'Hokkaido',
        '青森県' => 'Aomori',
        '岩手県' => 'Iwate',
        '宮城県' => 'Miyagi / Sendai',
        '秋田県' => 'Akita',
        '山形県' => 'Yamagata',
        '福島県' => 'Fukushima',
        '茨城県' => 'Ibaraki',
        '栃木県' => 'Tochigi',
        '群馬県' => 'Gunma',
        '埼玉県' => 'Saitama',
        '千葉県' => 'Chiba',
        '東京都' => 'Tokyo',
        '神奈川県' => 'Kanagawa / Yokohama',
        '新潟県' => 'Niigata',
        '富山県' => 'Toyama',
        '石川県' => 'Ishikawa',
        '福井県' => 'Fukui',
        '山梨県' => 'Yamanashi',
        '長野県' => 'Nagano',
        '岐阜県' => 'Gifu',
        '静岡県' => 'Shizuoka',
        '愛知県' => 'Aichi / Nagoya',
        '三重県' => 'Mie',
        '滋賀県' => 'Shiga',
        '京都府' => 'Kyoto',
        '大阪府' => 'Osaka',
        '兵庫県' => 'Hyogo / Kobe',
        '奈良県' => 'Nara',
        '和歌山県' => 'Wakayama',
        '鳥取県' => 'Tottori',
        '島根県' => 'Shimane',
        '岡山県' => 'Okayama',
        '広島県' => 'Hiroshima',
        '山口県' => 'Yamaguchi',
        '徳島県' => 'Tokushima',
        '香川県' => 'Kagawa',
        '愛媛県' => 'Ehime',
        '高知県' => 'Kochi',
        '福岡県' => 'Fukuoka',
        '佐賀県' => 'Saga',
        '長崎県' => 'Nagasaki',
        '熊本県' => 'Kumamoto',
        '大分県' => 'Oita',
        '宮崎県' => 'Miyazaki',
        '鹿児島県' => 'Kagoshima',
        '沖縄県' => 'Okinawa',
    ];

    public function portalKey(): string
    {
        return 'jp.mlit';
    }

    public function portalName(): string
    {
        return 'Jepang MLIT River & City Cams (47 Prefektur)';
    }

    public function fetchFeeds(): array
    {
        try {
            $prefResp = Http::connectTimeout(10)
                ->timeout(20)
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; MonitorBos/1.0)'])
                ->withOptions(['verify' => false])
                ->get(self::PREF_ENDPOINT);

            if (! $prefResp->successful()) {
                return [
                    'items' => [],
                    'error' => "Portal jp.mlit prefarea merespons HTTP {$prefResp->status()}.",
                ];
            }

            $prefJson = $prefResp->json();
            $prefs = is_array($prefJson) ? ($prefJson['prefs'] ?? []) : [];
            if (! is_array($prefs) || $prefs === []) {
                return ['items' => [], 'error' => 'Daftar prefektur MLIT Jepang kosong.'];
            }

            $targets = [];
            foreach ($prefs as $p) {
                if (! is_array($p)) {
                    continue;
                }
                $code = (int) ($p['prefCd'] ?? 0);
                // 101 is Hokkaido aggregate summary (actual Hokkaido sub-areas are 102..105)
                if ($code <= 0 || $code === 101) {
                    continue;
                }
                $jpName = trim((string) ($p['prefNm'] ?? ''));
                $altName = trim((string) ($p['altPrefNm'] ?? ''));
                $romaji = self::PREF_ROMAJI[$jpName] ?? ($jpName !== '' ? $jpName : "Area {$code}");
                $label = $altName !== '' ? "{$romaji} ({$altName})" : $romaji;
                $targets[(string) $code] = $label;
            }

            $items = [];
            $seen = [];

            foreach (array_chunk($targets, 10, true) as $batch) {
                $responses = Http::pool(function (Pool $pool) use ($batch): void {
                    foreach ($batch as $code => $label) {
                        $pool->as((string) $code)
                            ->connectTimeout(8)
                            ->timeout(15)
                            ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; MonitorBos/1.0)'])
                            ->withOptions(['verify' => false])
                            ->get(self::SCAM_BASE.$code.'.json');
                    }
                });

                foreach ($batch as $code => $prefLabel) {
                    $resp = $responses[(string) $code] ?? null;
                    if (! $resp instanceof Response || ! $resp->successful()) {
                        continue;
                    }

                    $data = $resp->json();
                    $features = is_array($data) ? ($data['features'] ?? []) : [];
                    if (! is_array($features) || $features === []) {
                        continue;
                    }

                    $active = [];
                    foreach ($features as $feat) {
                        if (! is_array($feat)) {
                            continue;
                        }
                        $props = $feat['properties'] ?? [];
                        if (! is_array($props) || ((int) ($props['pause'] ?? 0)) !== 0) {
                            continue;
                        }
                        $camId = trim((string) ($props['id'] ?? ''));
                        if ($camId === '') {
                            continue;
                        }
                        $active[] = $feat;
                    }

                    $total = count($active);
                    if ($total === 0) {
                        continue;
                    }

                    $step = $total > self::MAX_PER_PREF ? ($total / self::MAX_PER_PREF) : 1.0;
                    for ($idx = 0.0; (int) floor($idx) < $total; $idx += $step) {
                        $feat = $active[(int) floor($idx)] ?? null;
                        if (! is_array($feat)) {
                            continue;
                        }

                        $props = $feat['properties'] ?? [];
                        $coords = $feat['geometry']['coordinates'] ?? [];
                        $camId = trim((string) ($props['id'] ?? ''));
                        $camName = trim((string) ($props['name'] ?? ''));
                        $url = "https://cam.river.go.jp/cam/now/{$camId}.jpg";

                        if ($camId === '' || isset($seen[$url])) {
                            continue;
                        }
                        $seen[$url] = true;

                        $lng = isset($coords[0]) && is_numeric($coords[0]) ? (float) $coords[0] : null;
                        $lat = isset($coords[1]) && is_numeric($coords[1]) ? (float) $coords[1] : null;

                        $displayName = $camName !== '' ? "{$prefLabel} · {$camName}" : "{$prefLabel} Cam #{$camId}";

                        $items[] = [
                            'name' => $displayName,
                            'region' => 'Jepang',
                            'location' => "{$prefLabel}, Jepang (MLIT)",
                            'source_portal' => $this->portalKey(),
                            'category' => 'Publik',
                            'stream_url' => $url,
                            'stream_type' => 'MJPEG',
                            'latitude' => $lat,
                            'longitude' => $lng,
                            'status' => 'Online',
                        ];
                    }
                }
            }

            if ($items === []) {
                return ['items' => [], 'error' => 'Tidak ada kamera aktif yang berhasil diambil dari MLIT Jepang.'];
            }

            return ['items' => $items, 'error' => null];
        } catch (Throwable $e) {
            Log::error("[CCTV Sync:jp.mlit] {$e->getMessage()}");

            return ['items' => [], 'error' => "Gagal menghubungi jp.mlit: {$e->getMessage()}"];
        }
    }
}
