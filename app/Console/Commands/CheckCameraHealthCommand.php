<?php

namespace App\Console\Commands;

use App\Models\Camera;
use App\Services\CameraHealthService;
use Illuminate\Console\Command;

class CheckCameraHealthCommand extends Command
{
    protected $signature = 'cctv:check-health {--limit=50 : Maksimum kamera yang dicek per eksekusi} {--portal= : Filter portal sumber tertentu}';

    protected $description = 'Cek status Online/Offline stream CCTV secara paralel dan perbarui database.';

    public function handle(CameraHealthService $healthService): int
    {
        $limit = max(1, min((int) $this->option('limit'), 300));
        $portal = $this->option('portal');

        $query = Camera::query()->orderBy('last_checked_at')->orderBy('id');
        if (is_string($portal) && $portal !== '') {
            $query->where('source_portal', $portal);
        }

        $cameras = $query->limit($limit)->get();
        $this->info("Memeriksa kesehatan {$cameras->count()} kamera secara paralel...");

        $result = $healthService->checkBatch($cameras);

        $this->info(
            "Selesai: {$result['checked']} dicek | Online: {$result['online']} | Offline: {$result['offline']}"
        );

        return self::SUCCESS;
    }
}
