<?php

namespace App\Http\Controllers;

use App\Http\Requests\BulkImportCameraRequest;
use App\Jobs\SyncCctvSourcesJob;
use App\Services\CctvSourceSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(
        private readonly CctvSourceSyncService $syncService
    ) {}

    public function sync(Request $request): JsonResponse
    {
        $portal = $request->input('portal');
        $portal = is_string($portal) && $portal !== '' && $portal !== 'ALL' ? $portal : null;

        if ($request->boolean('async')) {
            SyncCctvSourcesJob::dispatch($portal);

            return response()->json([
                'queued' => true,
                'message' => 'Tugas sinkronisasi sumber CCTV telah dimasukkan ke antrean (Queue).',
            ], 202);
        }

        $summary = $this->syncService->syncAll($portal);

        return response()->json($summary);
    }

    public function bulkImport(BulkImportCameraRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $summary = $this->syncService->importBulk(
            $validated['payload'],
            $validated['category'],
            $validated['source_portal'],
            $validated['region'] ?? null,
            (bool) ($validated['use_proxy'] ?? false)
        );

        return response()->json($summary);
    }

    public function summary(): JsonResponse
    {
        return response()->json($this->syncService->getLastSummary());
    }
}
