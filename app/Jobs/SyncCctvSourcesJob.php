<?php

namespace App\Jobs;

use App\Services\CctvSourceSyncService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncCctvSourcesJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public function __construct(
        public readonly ?string $portal = null
    ) {}

    public function handle(CctvSourceSyncService $syncService): void
    {
        $syncService->syncAll($this->portal);
    }
}
