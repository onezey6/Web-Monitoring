<?php

namespace App\Console\Commands;

use App\Services\CameraRepairService;
use Illuminate\Console\Command;

class RepairOfflineCamerasCommand extends Command
{
    protected $signature = 'cctv:repair-offline
        {--limit=100 : Maksimum kamera Offline yang dicoba perbaiki}
        {--sync : Tarik ulang URL terbaru dari seluruh portal web sebelum memperbaiki}
        {--all-youtube : Hanya perbaiki format URL YouTube di database}';

    protected $description = 'Memperbaiki kamera CCTV Offline (normalisasi URL, fallback HTTP/HTTPS, promosi jalur cadangan, dan refresh portal web).';

    public function handle(CameraRepairService $repairService): int
    {
        if ($this->option('all-youtube')) {
            $fixed = $repairService->repairYouTubeUrls();
            $this->info("Normalisasi YouTube selesai: {$fixed} URL diperbaiki ke format Embed.");

            return self::SUCCESS;
        }

        $limit = max(1, min((int) $this->option('limit'), 300));
        $syncFirst = (bool) $this->option('sync');

        $this->info($syncFirst
            ? "Menjalankan Auto-Repair + Refresh Portal Web (maks. {$limit} kamera offline)..."
            : "Menjalankan Auto-Repair pada maks. {$limit} kamera offline...");

        $result = $repairService->repairOfflineBatch($limit, $syncFirst);
        $this->info($result['message']);

        return self::SUCCESS;
    }
}
