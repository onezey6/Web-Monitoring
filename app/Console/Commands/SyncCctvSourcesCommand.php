<?php

namespace App\Console\Commands;

use App\Services\CctvSourceSyncService;
use Illuminate\Console\Command;

class SyncCctvSourcesCommand extends Command
{
    protected $signature = 'cctv:sync-sources {--portal= : Filter portal tertentu (mis. jp.mlit, kr.seoul.topis, es.dgt, ca.511, is.vegagerdin, fi.digitraffic, us.iowa, us.511, global.worldcams, us.wsdot, hk.td, nz.nzta, uk.tfl, sg.lta, bogor.kota, surakarta.dishub, magelang.kota)}';

    protected $description = 'Sinkronisasi feed CCTV Publik Indonesia & Dunia dari seluruh portal resmi dengan deduplikasi 3 lapis.';

    public function handle(CctvSourceSyncService $syncService): int
    {
        $portal = $this->option('portal');
        $this->info('Memulai sinkronisasi sumber CCTV'.($portal ? " ({$portal})" : ' (semua portal)').'...');

        $summary = $syncService->syncAll($portal ?: null);

        $this->table(
            ['Portal', 'Diambil', 'Baru', 'Duplikat Digabung', 'Status/Catatan'],
            collect($summary['portals'])->map(fn (array $p): array => [
                $p['portal'],
                $p['fetched'],
                $p['created'],
                $p['merged'],
                $p['error'] ?: 'OK',
            ])->all()
        );

        $this->info($summary['message']);

        return self::SUCCESS;
    }
}
