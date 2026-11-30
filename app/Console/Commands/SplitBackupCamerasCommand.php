<?php

namespace App\Console\Commands;

use App\Services\CameraDeduplicationService;
use Illuminate\Console\Command;

class SplitBackupCamerasCommand extends Command
{
    protected $signature = 'cctv:split-backups';

    protected $description = 'Pecah seluruh entri backup_urls menjadi kartu kamera mandiri di dashboard.';

    public function handle(CameraDeduplicationService $deduplicationService): int
    {
        $this->info('Memecah stream backup menjadi kartu kamera mandiri...');
        $result = $deduplicationService->splitAllBackups();

        $this->info(sprintf(
            'Selesai: %d kamera induk diproses, %d kartu kamera baru dibuat, %d URL identik dilewati.',
            $result['parents_processed'],
            $result['created'],
            $result['skipped_duplicates']
        ));

        return self::SUCCESS;
    }
}
