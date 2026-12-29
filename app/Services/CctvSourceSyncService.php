<?php

namespace App\Services;

use App\Services\CctvAdapters\BogorKotaAdapter;
use App\Services\CctvAdapters\CctvAdapterInterface;
use App\Services\CctvAdapters\CctvNusantaraAdapter;
use App\Services\CctvAdapters\GenericAdapter;
use App\Services\CctvAdapters\GlobalCanada511Adapter;
use App\Services\CctvAdapters\GlobalFinlandDigitrafficAdapter;
use App\Services\CctvAdapters\GlobalHongKongAdapter;
use App\Services\CctvAdapters\GlobalIcelandAdapter;
use App\Services\CctvAdapters\GlobalJapanMlitAdapter;
use App\Services\CctvAdapters\GlobalKoreaSeoulTopisAdapter;
use App\Services\CctvAdapters\GlobalNewZealandAdapter;
use App\Services\CctvAdapters\GlobalSingaporeLtaAdapter;
use App\Services\CctvAdapters\GlobalSpainDgtAdapter;
use App\Services\CctvAdapters\GlobalUkTflAdapter;
use App\Services\CctvAdapters\GlobalUs511Adapter;
use App\Services\CctvAdapters\GlobalUsIowaAdapter;
use App\Services\CctvAdapters\GlobalUsWsdotAdapter;
use App\Services\CctvAdapters\GlobalWorldWebcamsAdapter;
use App\Services\CctvAdapters\JakCctvAdapter;
use App\Services\CctvAdapters\MagelangKotaAdapter;
use App\Services\CctvAdapters\MalangKotaAdapter;
use App\Services\CctvAdapters\MatanyaBatamAdapter;
use App\Services\CctvAdapters\PelindungBandungAdapter;
use App\Services\CctvAdapters\RtrwSiteAdapter;
use App\Services\CctvAdapters\SurakartaKotaAdapter;
use App\Services\CctvAdapters\TrafikLiveAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CctvSourceSyncService
{
    public const CACHE_KEY_LAST_SYNC = 'cctv:last_sync_summary';

    /** @var array<int, CctvAdapterInterface> */
    private array $adapters;

    public function __construct(
        private readonly CameraDeduplicationService $deduplicationService,
        private readonly GenericAdapter $genericAdapter,
        RtrwSiteAdapter $rtrwSiteAdapter,
        JakCctvAdapter $jakCctvAdapter,
        MatanyaBatamAdapter $matanyaBatamAdapter,
        CctvNusantaraAdapter $cctvNusantaraAdapter,
        TrafikLiveAdapter $trafikLiveAdapter,
        MalangKotaAdapter $malangKotaAdapter,
        PelindungBandungAdapter $pelindungBandungAdapter,
        BogorKotaAdapter $bogorKotaAdapter,
        SurakartaKotaAdapter $surakartaKotaAdapter,
        MagelangKotaAdapter $magelangKotaAdapter,
        GlobalUsWsdotAdapter $globalUsWsdotAdapter,
        GlobalUsIowaAdapter $globalUsIowaAdapter,
        GlobalUs511Adapter $globalUs511Adapter,
        GlobalCanada511Adapter $globalCanada511Adapter,
        GlobalSpainDgtAdapter $globalSpainDgtAdapter,
        GlobalIcelandAdapter $globalIcelandAdapter,
        GlobalFinlandDigitrafficAdapter $globalFinlandDigitrafficAdapter,
        GlobalJapanMlitAdapter $globalJapanMlitAdapter,
        GlobalKoreaSeoulTopisAdapter $globalKoreaSeoulTopisAdapter,
        GlobalHongKongAdapter $globalHongKongAdapter,
        GlobalNewZealandAdapter $globalNewZealandAdapter,
        GlobalUkTflAdapter $globalUkTflAdapter,
        GlobalSingaporeLtaAdapter $globalSingaporeLtaAdapter,
        GlobalWorldWebcamsAdapter $globalWorldWebcamsAdapter
    ) {
        $this->adapters = [
            $rtrwSiteAdapter,
            $jakCctvAdapter,
            $matanyaBatamAdapter,
            $cctvNusantaraAdapter,
            $trafikLiveAdapter,
            $malangKotaAdapter,
            $pelindungBandungAdapter,
            $bogorKotaAdapter,
            $surakartaKotaAdapter,
            $magelangKotaAdapter,
            $globalUsWsdotAdapter,
            $globalUsIowaAdapter,
            $globalUs511Adapter,
            $globalCanada511Adapter,
            $globalSpainDgtAdapter,
            $globalIcelandAdapter,
            $globalFinlandDigitrafficAdapter,
            $globalJapanMlitAdapter,
            $globalKoreaSeoulTopisAdapter,
            $globalHongKongAdapter,
            $globalNewZealandAdapter,
            $globalUkTflAdapter,
            $globalSingaporeLtaAdapter,
            $globalWorldWebcamsAdapter,
        ];
    }

    /**
     * Synchronize all 5 public CCTV portal adapters (or a specific portal key).
     *
     * @return array<string, mixed>
     */
    public function syncAll(?string $onlyPortal = null): array
    {
        $created = 0;
        $merged = 0;
        $skipped = 0;
        $portalResults = [];
        $dedupLogs = [];

        foreach ($this->adapters as $adapter) {
            if ($onlyPortal !== null && $adapter->portalKey() !== $onlyPortal) {
                continue;
            }

            $result = $adapter->fetchFeeds();
            $items = $result['items'] ?? [];
            $error = $result['error'] ?? null;

            $portalCreated = 0;
            $portalMerged = 0;

            foreach (array_chunk($items, 250) as $chunk) {
                DB::transaction(function () use ($chunk, $adapter, &$created, &$merged, &$skipped, &$portalCreated, &$portalMerged, &$dedupLogs): void {
                    foreach ($chunk as $item) {
                        try {
                            $res = $this->deduplicationService->storeOrMerge($item);
                            if ($res['action'] === 'created') {
                                $created++;
                                $portalCreated++;
                            } else {
                                $merged++;
                                $portalMerged++;
                                if (count($dedupLogs) < 50) {
                                    $dedupLogs[] = [
                                        'camera_code' => $res['camera']->camera_code,
                                        'camera_name' => $res['camera']->name,
                                        'merged_portal' => $item['source_portal'] ?? $adapter->portalKey(),
                                        'reason' => $res['reason'] ?? 'Duplikat',
                                        'timestamp' => now()->format('H:i:s'),
                                    ];
                                }
                            }
                        } catch (Throwable $e) {
                            $skipped++;
                            Log::warning("[CCTV Sync:{$adapter->portalKey()}] Skipped item: {$e->getMessage()}");
                        }
                    }
                });
            }

            $portalResults[] = [
                'portal' => $adapter->portalKey(),
                'name' => $adapter->portalName(),
                'fetched' => count($items),
                'created' => $portalCreated,
                'merged' => $portalMerged,
                'error' => $error,
            ];
        }

        $summary = [
            'synced_at' => now()->toIso8601String(),
            'synced_at_human' => now()->format('d/m/Y H:i:s'),
            'created' => $created,
            'merged' => $merged,
            'skipped' => $skipped,
            'message' => "Sync selesai: {$created} kamera baru ditambahkan, {$merged} kamera duplikat disaring & digabung sebagai jalur cadangan.",
            'portals' => $portalResults,
            'dedup_logs' => array_slice($dedupLogs, 0, 50),
        ];

        Cache::put(self::CACHE_KEY_LAST_SYNC, $summary, now()->addDays(7));

        return $summary;
    }

    /**
     * Bulk import raw JSON / URL lines / M3U using GenericAdapter + 3-layer deduplication.
     *
     * @return array<string, mixed>
     */
    public function importBulk(
        string $rawPayload,
        string $category = 'Publik',
        string $sourcePortal = 'Manual',
        ?string $region = null,
        bool $useProxy = false
    ): array {
        $items = $this->genericAdapter->parseBulkPayload(
            $rawPayload,
            $category,
            $sourcePortal,
            $region,
            $useProxy
        );

        $created = 0;
        $merged = 0;
        $skipped = 0;
        $dedupLogs = [];

        foreach ($items as $item) {
            try {
                $res = $this->deduplicationService->storeOrMerge($item);
                if ($res['action'] === 'created') {
                    $created++;
                } else {
                    $merged++;
                    $dedupLogs[] = [
                        'camera_code' => $res['camera']->camera_code,
                        'camera_name' => $res['camera']->name,
                        'merged_portal' => $item['source_portal'] ?? $sourcePortal,
                        'reason' => $res['reason'] ?? 'Duplikat',
                        'timestamp' => now()->format('H:i:s'),
                    ];
                }
            } catch (Throwable $e) {
                $skipped++;
                Log::warning("[CCTV Bulk Import] Skipped item: {$e->getMessage()}");
            }
        }

        $summary = [
            'synced_at' => now()->toIso8601String(),
            'synced_at_human' => now()->format('d/m/Y H:i:s'),
            'created' => $created,
            'merged' => $merged,
            'skipped' => $skipped,
            'message' => "Import selesai: {$created} kamera baru ditambahkan, {$merged} duplikat disaring & digabung.",
            'portals' => [[
                'portal' => $sourcePortal,
                'name' => 'Import Cepat / Bulk URL',
                'fetched' => count($items),
                'created' => $created,
                'merged' => $merged,
                'error' => null,
            ]],
            'dedup_logs' => array_slice($dedupLogs, 0, 50),
        ];

        Cache::put(self::CACHE_KEY_LAST_SYNC, $summary, now()->addDays(7));

        return $summary;
    }

    public function getLastSummary(): array
    {
        return Cache::get(self::CACHE_KEY_LAST_SYNC, [
            'synced_at' => null,
            'synced_at_human' => 'Belum pernah',
            'created' => 0,
            'merged' => 0,
            'skipped' => 0,
            'message' => 'Belum ada riwayat sinkronisasi.',
            'portals' => [],
            'dedup_logs' => [],
        ]);
    }
}
