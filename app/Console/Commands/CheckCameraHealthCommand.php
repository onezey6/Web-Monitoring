<?php

namespace App\Console\Commands;

use App\Models\Camera;
use App\Services\CameraHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class CheckCameraHealthCommand extends Command
{
    protected $signature = 'cctv:check-health
        {--limit=50 : Maksimum kamera yang dicek per eksekusi}
        {--portal= : Filter portal sumber tertentu}
        {--priority : Cek seluruh sektor prioritas (Monas, DPR MPR, Bundaran HI, & Favorit)}';

    protected $description = 'Cek status Online/Offline stream CCTV secara paralel dan perbarui database.';

    public function handle(CameraHealthService $healthService): int
    {
        if ($this->option('priority')) {
            $priorityCameras = Camera::query()
                ->where('is_pinned', true)
                ->orWhereIn('region', ['Sekitar Monas', 'Sekitar DPR MPR', 'Thamrin', 'Sekitar Bundaran HI'])
                ->orWhere('name', 'like', '%Monas%')
                ->orWhere('location', 'like', '%Monas%')
                ->orWhere('name', 'like', '%Thamrin%')
                ->orWhere('location', 'like', '%Thamrin%')
                ->orWhere('name', 'like', '%Bundaran HI%')
                ->orWhere('location', 'like', '%Bundaran HI%')
                ->orWhere('name', 'like', '%DPR%')
                ->orWhere('location', 'like', '%DPR%')
                ->orderBy('last_checked_at')
                ->limit(160)
                ->get();

            $this->info("Memeriksa kesehatan {$priorityCameras->count()} kamera sektor prioritas...");

            $checked = 0;
            $online = 0;
            $offline = 0;

            foreach ($priorityCameras->chunk(20) as $batch) {
                $res = $healthService->checkBatch($batch);
                $checked += $res['checked'];
                $online += $res['online'];
                $offline += $res['offline'];
            }

            Cache::forget('cctv:kpi_summary');

            $this->info("Sektor prioritas selesai: {$checked} dicek | Online: {$online} | Offline: {$offline}");

            return self::SUCCESS;
        }

        $limit = max(1, min((int) $this->option('limit'), 300));
        $portal = $this->option('portal');

        $query = Camera::query()->orderBy('last_checked_at')->orderBy('id');
        if (is_string($portal) && $portal !== '') {
            $query->where('source_portal', $portal);
        }

        $cameras = $query->limit($limit)->get();
        $this->info("Memeriksa kesehatan {$cameras->count()} kamera secara paralel...");

        $result = $healthService->checkBatch($cameras);
        Cache::forget('cctv:kpi_summary');

        $this->info(
            "Selesai: {$result['checked']} dicek | Online: {$result['online']} | Offline: {$result['offline']}"
        );

        return self::SUCCESS;
    }
}
