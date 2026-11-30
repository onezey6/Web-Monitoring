<?php

namespace App\Console\Commands;

use App\Services\CameraDeduplicationService;
use Illuminate\Console\Command;

class CleanDuplicateMirrorsCommand extends Command
{
    protected $signature = 'cctv:clean-mirrors';

    protected $description = 'Satukan kamera kembar lintas-format/lintas-portal (pilih stream terbaik) dan perbaiki nama generik Index/Playlist.';

    public function handle(CameraDeduplicationService $deduplicationService): int
    {
        $this->info('Memindai kamera kembar lintas-portal & membersihkan nama generik...');
        $result = $deduplicationService->deduplicateCanonicalMirrorsAndFixNames();

        $this->info(sprintf(
            'Selesai: %d grup mirror ditemukan, %d kartu ganda dihapus, %d nama kamera diperbaiki.',
            $result['mirror_groups'],
            $result['removed'],
            $result['renamed']
        ));

        return self::SUCCESS;
    }
}
