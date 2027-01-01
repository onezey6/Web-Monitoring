<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCameraRequest;
use App\Http\Requests\UpdateCameraRequest;
use App\Models\Camera;
use App\Models\CameraIncident;
use App\Models\Drone;
use App\Models\UserPreference;
use App\Services\CameraCodeService;
use App\Services\CameraDeduplicationService;
use App\Services\CameraHealthService;
use App\Services\CameraRepairService;
use App\Services\CctvSourceSyncService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CameraController extends Controller
{
    private const FOREIGN_REGIONS = [
        'Amerika Serikat (Washington)',
        'Amerika Serikat (Iowa)',
        'Amerika Serikat (Florida)',
        'Amerika Serikat (Georgia)',
        'Amerika Serikat (Pennsylvania)',
        'Amerika Serikat (Nevada)',
        'Amerika Serikat (Arizona)',
        'Amerika Serikat (Idaho)',
        'Amerika Serikat (Connecticut)',
        'Amerika Serikat (Louisiana)',
        'Amerika Serikat (Alaska)',
        'Amerika Serikat (New York)',
        'Kanada',
        'Spanyol',
        'Islandia',
        'Hong Kong',
        'Selandia Baru',
        'Inggris (London)',
        'Finlandia',
        'Norwegia',
        'Malaysia (Kuala Lumpur)',
        'Singapura',
        'Jepang',
        'Korea Selatan',
        'Taiwan',
        'Australia',
        'Arab Saudi',
        'Italia',
    ];

    public function __construct(
        private readonly CameraCodeService $cameraCodeService,
        private readonly CameraDeduplicationService $deduplicationService,
        private readonly CctvSourceSyncService $syncService,
        private readonly CameraHealthService $healthService,
        private readonly CameraRepairService $repairService
    ) {}

    public function dashboard(Request $request): View
    {
        $preference = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        $portals = Camera::query()
            ->select('source_portal')
            ->distinct()
            ->orderBy('source_portal')
            ->pluck('source_portal')
            ->merge(array_keys(config('cctv.sync.portals', [])))
            ->unique()
            ->values();

        $regionCounts = Camera::query()
            ->whereNotNull('region')
            ->where('region', '!=', '')
            ->selectRaw('region, COUNT(*) as total')
            ->groupBy('region')
            ->orderBy('region')
            ->get();

        $domesticRegions = $regionCounts->whereNotIn('region', self::FOREIGN_REGIONS)->values();
        $internationalRegions = $regionCounts->whereIn('region', self::FOREIGN_REGIONS)->values();

        $savedSelectedIds = array_values(array_unique(array_map('intval', $preference->selected_camera_ids ?? [])));
        $initialSelectedCameras = $this->fetchSerializedCamerasByOrderedIds($savedSelectedIds);

        return view('dashboard', [
            'preference' => $preference,
            'portals' => $portals,
            'domesticRegions' => $domesticRegions,
            'internationalRegions' => $internationalRegions,
            'nextCode' => $this->cameraCodeService->previewNextCode(),
            'go2rtcBaseUrl' => config('cctv.go2rtc_base_url'),
            'lastSync' => $this->syncService->getLastSummary(),
            'isAdmin' => $request->user()->isAdmin(),
            'initialSelectedCameras' => $initialSelectedCameras,
            'droneTotalCount' => Drone::query()->count(),
            'droneLiveCount' => Drone::query()->where('status', 'Live')->count(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->integer('per_page', 12), 1), 48);
        $page = max((int) $request->integer('page', 1), 1);
        $rawIds = trim($request->string('ids')->toString());
        $category = $request->string('category')->toString();

        $requestedIds = $this->parseCameraIdList($rawIds);

        if ($requestedIds !== [] || $category === 'Pilihan') {
            $targetIds = $requestedIds !== []
                ? $requestedIds
                : $this->getUserSelectedCameraIds($request);

            $matchingCameras = $this->fetchCamerasByOrderedIds(
                $targetIds,
                $requestedIds === [] ? $request : null
            );

            $total = count($matchingCameras);
            $lastPage = max((int) ceil($total / $perPage), 1);
            $currentPage = min($page, $lastPage);
            $slice = array_slice($matchingCameras, ($currentPage - 1) * $perPage, $perPage);

            $items = collect($slice)->map(fn (Camera $cam): array => $this->serializeCamera($cam));
            $meta = [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
                'next_code' => $this->cameraCodeService->previewNextCode(),
            ];
        } else {
            $query = $this->buildFilteredQuery($request)->withCount('incidents');

            if ($request->string('category')->toString() === 'Sekitar DPR MPR') {
                // Kamera Jakarta tampil lebih dulu; kamera DPR/MPR dari luar Jakarta diletakkan paling belakang.
                $query->orderByRaw("CASE WHEN region IN ('Sekitar DPR MPR', 'DKI Jakarta') THEN 0 ELSE 1 END");
            }

            $paginator = $query
                ->orderByRaw("CASE WHEN status = 'Online' THEN 0 ELSE 1 END")
                ->orderByDesc('is_pinned')
                ->orderByRaw("CASE
                    WHEN status = 'Online' AND last_checked_at IS NOT NULL AND stream_type IN ('HLS', 'MP4', 'RTSP_BRIDGE') THEN 0
                    WHEN status = 'Online' AND stream_type IN ('HLS', 'MP4', 'RTSP_BRIDGE') THEN 1
                    WHEN status = 'Online' AND last_checked_at IS NOT NULL AND stream_type = 'MJPEG' THEN 2
                    WHEN status = 'Online' AND stream_type = 'MJPEG' THEN 3
                    WHEN status = 'Online' AND last_checked_at IS NOT NULL THEN 4
                    ELSE 5
                END")
                ->orderByDesc('last_checked_at')
                ->orderByDesc('id')
                ->paginate($perPage);

            $items = $paginator->getCollection()->map(fn (Camera $cam): array => $this->serializeCamera($cam));
            $meta = [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'next_code' => $this->cameraCodeService->previewNextCode(),
            ];
        }

        $kpi = Cache::remember('cctv:kpi_summary', 30, function (): array {
            $totalUnique = Camera::count();
            $totalOnline = Camera::where('status', 'Online')->count();
            $totalOffline = Camera::where('status', 'Offline')->count();
            $totalPinned = Camera::where('is_pinned', true)->count();
            $totalWithGps = Camera::whereNotNull('latitude')->whereNotNull('longitude')->count();
            $totalMergedBackups = (int) Camera::query()
                ->whereNotNull('backup_urls')
                ->where('backup_urls', '!=', '[]')
                ->get(['backup_urls'])
                ->sum(fn (Camera $c): int => count($c->backup_urls ?? []));

            $lastSync = $this->syncService->getLastSummary();

            return [
                'total_unique' => $totalUnique,
                'online' => $totalOnline,
                'offline' => $totalOffline,
                'pinned' => $totalPinned,
                'with_gps' => $totalWithGps,
                'dedup_filtered' => $totalMergedBackups + (int) ($lastSync['merged'] ?? 0),
                'backup_streams' => $totalMergedBackups,
            ];
        });

        return response()->json([
            'data' => $items,
            'meta' => $meta,
            'kpi' => $kpi,
        ]);
    }

    public function mapPoints(Request $request): JsonResponse
    {
        $requestedIds = $this->parseCameraIdList(trim($request->string('ids')->toString()));
        $category = $request->string('category')->toString();
        $includeBounds = $request->boolean('include_bounds');
        $bbox = $this->extractBoundingBox($request);

        if ($requestedIds !== [] || $category === 'Pilihan') {
            $targetIds = $requestedIds !== []
                ? $requestedIds
                : $this->getUserSelectedCameraIds($request);

            $matchingCameras = collect($this->fetchCamerasByOrderedIds(
                $targetIds,
                $requestedIds === [] ? $request : null
            ));

            $totalMatching = $matchingCameras->count();
            $gpsCameras = $matchingCameras
                ->filter(fn (Camera $cam): bool => $this->hasValidGps($cam))
                ->values();
            $totalWithGps = $gpsCameras->count();
            $totalWithoutGps = max(0, $totalMatching - $totalWithGps);

            $bounds = $includeBounds ? $this->computeBoundsFromCollection($gpsCameras) : null;

            $viewportCameras = $bbox !== null
                ? $gpsCameras->filter(fn (Camera $cam): bool => $this->isWithinBoundingBox((float) $cam->latitude, (float) $cam->longitude, $bbox))->values()
                : $gpsCameras;

            $inViewport = $viewportCameras->count();
            $points = $viewportCameras
                ->take(2500)
                ->map(fn (Camera $cam): array => $this->serializeMapPoint($cam))
                ->values();

            $response = [
                'mode' => 'points',
                'clusters' => [],
                'points' => $points,
                'meta' => [
                    'total_matching' => $totalMatching,
                    'total_with_gps' => $totalWithGps,
                    'total_without_gps' => $totalWithoutGps,
                    'in_viewport' => $inViewport,
                    'returned' => $points->count(),
                    'mode' => 'points',
                ],
            ];

            if ($bounds !== null) {
                $response['bounds'] = $bounds;
            }

            return response()->json($response);
        }

        $baseQuery = $this->buildFilteredQuery($request);
        $totalMatching = (clone $baseQuery)->count();
        $gpsQuery = $this->applyValidGpsFilter(clone $baseQuery);
        $totalWithGps = (clone $gpsQuery)->count();
        $totalWithoutGps = max(0, $totalMatching - $totalWithGps);

        $bounds = null;
        if ($includeBounds && $totalWithGps > 0) {
            $boundsRow = (clone $gpsQuery)
                ->selectRaw('MIN(latitude) as min_lat, MAX(latitude) as max_lat, MIN(longitude) as min_lng, MAX(longitude) as max_lng')
                ->first();

            if ($boundsRow !== null && $boundsRow->min_lat !== null) {
                $bounds = [
                    'min_lat' => (float) $boundsRow->min_lat,
                    'max_lat' => (float) $boundsRow->max_lat,
                    'min_lng' => (float) $boundsRow->min_lng,
                    'max_lng' => (float) $boundsRow->max_lng,
                ];
            }
        }

        $viewportQuery = clone $gpsQuery;
        if ($bbox !== null) {
            $viewportQuery->whereBetween('latitude', [$bbox['south'], $bbox['north']]);
            if ($bbox['west'] <= $bbox['east']) {
                $viewportQuery->whereBetween('longitude', [$bbox['west'], $bbox['east']]);
            } else {
                $viewportQuery->where(function (Builder $sub) use ($bbox): void {
                    $sub->where('longitude', '>=', $bbox['west'])
                        ->orWhere('longitude', '<=', $bbox['east']);
                });
            }
        }

        $inViewport = (clone $viewportQuery)->count();
        $useCluster = $request->boolean('cluster');
        $zoom = max(1, min(20, (int) $request->integer('zoom', 5)));
        $clusterThreshold = max(1, (int) $request->integer('cluster_threshold', 2000));

        if ($useCluster && $inViewport > $clusterThreshold && $zoom < 13) {
            $cellSize = match (true) {
                $zoom <= 2 => 10.0,
                $zoom <= 4 => 5.0,
                $zoom <= 6 => 2.0,
                $zoom <= 8 => 0.6,
                $zoom <= 10 => 0.2,
                default => 0.05,
            };

            $clusters = (clone $viewportQuery)
                ->selectRaw("
                    COUNT(*) as total,
                    SUM(CASE WHEN status = 'Online' THEN 1 ELSE 0 END) as online_count,
                    SUM(CASE WHEN status = 'Offline' THEN 1 ELSE 0 END) as offline_count,
                    AVG(latitude) as lat,
                    AVG(longitude) as lng,
                    MIN(latitude) as min_lat,
                    MAX(latitude) as max_lat,
                    MIN(longitude) as min_lng,
                    MAX(longitude) as max_lng,
                    MIN(region) as sample_region
                ")
                ->groupByRaw("ROUND(latitude / {$cellSize}), ROUND(longitude / {$cellSize})")
                ->orderByDesc('total')
                ->get()
                ->map(fn (object $row): array => [
                    'lat' => (float) $row->lat,
                    'lng' => (float) $row->lng,
                    'count' => (int) $row->total,
                    'online_count' => (int) $row->online_count,
                    'offline_count' => (int) $row->offline_count,
                    'min_lat' => (float) $row->min_lat,
                    'max_lat' => (float) $row->max_lat,
                    'min_lng' => (float) $row->min_lng,
                    'max_lng' => (float) $row->max_lng,
                    'sample_region' => $row->sample_region,
                ])
                ->values();

            $response = [
                'mode' => 'clusters',
                'clusters' => $clusters,
                'points' => [],
                'meta' => [
                    'total_matching' => $totalMatching,
                    'total_with_gps' => $totalWithGps,
                    'total_without_gps' => $totalWithoutGps,
                    'in_viewport' => $inViewport,
                    'returned' => $clusters->count(),
                    'mode' => 'clusters',
                ],
            ];

            if ($bounds !== null) {
                $response['bounds'] = $bounds;
            }

            return response()->json($response);
        }

        $cameras = (clone $viewportQuery)
            ->orderByRaw("CASE WHEN status = 'Online' THEN 0 ELSE 1 END")
            ->orderByDesc('is_pinned')
            ->orderByDesc('id')
            ->limit(2500)
            ->get();

        $points = $cameras
            ->map(fn (Camera $cam): array => $this->serializeMapPoint($cam))
            ->values();

        $response = [
            'mode' => 'points',
            'clusters' => [],
            'points' => $points,
            'meta' => [
                'total_matching' => $totalMatching,
                'total_with_gps' => $totalWithGps,
                'total_without_gps' => $totalWithoutGps,
                'in_viewport' => $inViewport,
                'returned' => $points->count(),
                'mode' => 'points',
            ],
        ];

        if ($bounds !== null) {
            $response['bounds'] = $bounds;
        }

        return response()->json($response);
    }

    public function selectFiltered(Request $request): JsonResponse
    {
        $onlyOnline = $request->boolean('only_online', false);
        $query = $this->buildFilteredQuery($request);

        if ($onlyOnline) {
            $query->where('status', 'Online');
        }

        $matchedIds = $query
            ->orderByRaw("CASE WHEN status = 'Online' THEN 0 ELSE 1 END")
            ->orderByDesc('is_pinned')
            ->orderByDesc('id')
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $pref = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            [
                'active_theme' => 'dark',
                'default_grid' => '4x4',
                'custom_presets' => [],
                'selected_camera_ids' => [],
            ]
        );

        $existingIds = array_values(array_unique(array_map('intval', $pref->selected_camera_ids ?? [])));
        $existingSet = array_flip($existingIds);
        $added = 0;

        foreach ($matchedIds as $camId) {
            if (! isset($existingSet[$camId])) {
                $existingIds[] = $camId;
                $existingSet[$camId] = true;
                $added++;
            }
        }

        $pref->update(['selected_camera_ids' => $existingIds]);
        $serialized = $this->fetchSerializedCamerasByOrderedIds($existingIds);

        return response()->json([
            'added' => $added,
            'total_selected' => count($serialized),
            'selected_cameras' => $serialized,
            'message' => $added > 0
                ? "{$added} kamera ditambahkan ke CCTV Pilihan (total ".count($serialized).' kamera).'
                : 'Semua kamera dari filter/sektor ini sudah ada di CCTV Pilihan (total '.count($serialized).' kamera).',
        ]);
    }

    public function store(StoreCameraRequest $request): JsonResponse
    {
        $data = $request->validated();
        if (empty($data['source_portal'])) {
            $data['source_portal'] = $data['category'] === 'Kantor' ? 'Manual/Kantor' : 'Manual';
        }

        $result = $this->deduplicationService->storeOrMerge($data);
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'action' => $result['action'],
            'message' => $result['action'] === 'merged'
                ? "Kamera terdeteksi duplikat ({$result['reason']}). URL digabung sebagai jalur cadangan pada {$result['camera']->camera_code}."
                : "Kamera {$result['camera']->camera_code} berhasil ditambahkan.",
            'camera' => $this->serializeCamera($result['camera']),
            'next_code' => $this->cameraCodeService->previewNextCode(),
        ], $result['action'] === 'created' ? 201 : 200);
    }

    public function update(UpdateCameraRequest $request, Camera $camera): JsonResponse
    {
        $data = $request->validated();

        if (isset($data['stream_url'])) {
            $parsed = $this->deduplicationService->parseUniversalStreamInput(
                $data['stream_url'],
                $data['stream_type'] ?? null
            );
            $data['stream_url'] = $parsed['stream_url'];
            $data['stream_type'] = $parsed['stream_type'];
        }

        if (isset($data['name'])) {
            $data['normalized_name'] = $this->deduplicationService->normalizeName($data['name']);
        }
        if (array_key_exists('region', $data)) {
            $data['region'] = $this->deduplicationService->normalizeRegion($data['region']);
        }

        $camera->update($data);
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'message' => "Kamera {$camera->camera_code} berhasil diperbarui.",
            'camera' => $this->serializeCamera($camera->fresh()->loadCount('incidents')),
        ]);
    }

    public function destroy(Camera $camera): JsonResponse
    {
        $code = $camera->camera_code;
        $camera->delete();
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'message' => "Kamera {$code} berhasil dihapus.",
            'next_code' => $this->cameraCodeService->previewNextCode(),
        ]);
    }

    public function toggleStatus(Request $request, Camera $camera): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:Online,Offline'],
        ]);

        $camera->update([
            'status' => $validated['status'],
            'last_checked_at' => now(),
        ]);
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'message' => "Status {$camera->camera_code} diubah ke {$validated['status']}.",
            'camera' => $this->serializeCamera($camera->fresh()->loadCount('incidents')),
        ]);
    }

    public function togglePin(Camera $camera): JsonResponse
    {
        $camera->update(['is_pinned' => ! $camera->is_pinned]);
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'message' => $camera->is_pinned
                ? "{$camera->camera_code} disematkan ke Pantauan Favorit."
                : "{$camera->camera_code} dilepas dari Pantauan Favorit.",
            'camera' => $this->serializeCamera($camera->fresh()->loadCount('incidents')),
        ]);
    }

    public function checkHealthBatch(Request $request): JsonResponse
    {
        $cameras = $this->buildFilteredQuery($request)
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_checked_at')
            ->orderByDesc('id')
            ->limit(24)
            ->get();

        $result = $this->healthService->checkBatch($cameras);
        Cache::forget('cctv:kpi_summary');

        return response()->json([
            'message' => "Skrining CCTV nyala selesai ({$result['checked']} dicek): {$result['online']} Online (tampil depan), {$result['offline']} Offline (dipindah ke akhir).",
            'result' => $result,
        ]);
    }

    public function repairOffline(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
            'sync' => ['nullable', 'boolean'],
            'camera_id' => ['nullable', 'integer', 'exists:cameras,id'],
        ]);

        $cameraId = isset($validated['camera_id']) ? (int) $validated['camera_id'] : null;
        $limit = isset($validated['limit']) ? (int) $validated['limit'] : 40;
        $syncFirst = (bool) ($validated['sync'] ?? false);

        $summary = $this->repairService->repairOfflineBatch($limit, $syncFirst, $cameraId);

        $payload = [
            'message' => $summary['message'],
            'summary' => $summary,
        ];

        if ($cameraId !== null) {
            $cam = Camera::query()->withCount('incidents')->find($cameraId);
            if ($cam !== null) {
                $payload['camera'] = $this->serializeCamera($cam);
            }
        }

        return response()->json($payload);
    }

    public function incidents(Camera $camera): JsonResponse
    {
        $logs = $camera->incidents()
            ->with('user:id,name')
            ->limit(25)
            ->get()
            ->map(fn (CameraIncident $inc): array => [
                'id' => $inc->id,
                'severity' => $inc->severity,
                'note' => $inc->note,
                'operator' => $inc->user?->name ?? 'Admin',
                'captured_at' => $inc->captured_at?->format('d/m/Y H:i:s'),
            ]);

        return response()->json(['incidents' => $logs]);
    }

    public function recentIncidents(): JsonResponse
    {
        $logs = CameraIncident::query()
            ->with(['camera:id,camera_code,name,region', 'user:id,name'])
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (CameraIncident $inc): array => [
                'id' => $inc->id,
                'severity' => $inc->severity,
                'note' => $inc->note,
                'camera_code' => $inc->camera?->camera_code ?? 'CCTV',
                'camera_name' => $inc->camera?->name ?? 'Kamera',
                'region' => $inc->camera?->region ?? 'Umum',
                'operator' => $inc->user?->name ?? 'Operator',
                'captured_at' => $inc->captured_at?->format('H:i') ?? now()->format('H:i'),
            ]);

        return response()->json(['incidents' => $logs]);
    }

    public function storeIncident(Request $request, Camera $camera): JsonResponse
    {
        $validated = $request->validate([
            'severity' => ['required', 'in:info,warning,critical'],
            'note' => ['required', 'string', 'max:1000'],
        ]);

        $incident = $camera->incidents()->create([
            'user_id' => $request->user()->id,
            'severity' => $validated['severity'],
            'note' => trim($validated['note']),
            'captured_at' => now(),
        ]);

        return response()->json([
            'message' => "Catatan insiden tersimpan untuk {$camera->camera_code}.",
            'incident' => [
                'id' => $incident->id,
                'severity' => $incident->severity,
                'note' => $incident->note,
                'operator' => $request->user()->name,
                'captured_at' => $incident->captured_at->format('d/m/Y H:i:s'),
            ],
            'incidents_count' => $camera->incidents()->count(),
        ], 201);
    }

    public function exportIncidents(): StreamedResponse
    {
        $filename = 'laporan-insiden-cctv-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM so Microsoft Excel on Windows reads columns & accents cleanly
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Waktu Kejadian', 'Kode Kamera', 'Nama Kamera', 'Wilayah', 'Tingkat Keparahan', 'Catatan Insiden', 'Operator']);

            $sanitizeCell = static function (?string $val): string {
                $str = trim((string) $val);
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@'], true)) {
                    return "'".$str;
                }

                return $str;
            };

            CameraIncident::query()
                ->with(['camera:id,camera_code,name,region', 'user:id,name'])
                ->orderByDesc('captured_at')
                ->orderByDesc('id')
                ->chunk(200, function ($rows) use ($out, $sanitizeCell): void {
                    foreach ($rows as $inc) {
                        fputcsv($out, [
                            $inc->captured_at?->format('Y-m-d H:i:s') ?? '',
                            $sanitizeCell($inc->camera?->camera_code),
                            $sanitizeCell($inc->camera?->name),
                            $sanitizeCell($inc->camera?->region),
                            strtoupper((string) $inc->severity),
                            $sanitizeCell($inc->note),
                            $sanitizeCell($inc->user?->name ?? 'Admin'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return list<int>
     */
    private function parseCameraIdList(string $rawIds): array
    {
        if ($rawIds === '') {
            return [];
        }

        $ids = [];
        foreach (explode(',', $rawIds) as $part) {
            $intId = (int) trim($part);
            if ($intId > 0) {
                $ids[] = $intId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<int>
     */
    private function getUserSelectedCameraIds(Request $request): array
    {
        $pref = UserPreference::query()->where('user_id', $request->user()?->id)->first();
        if (! $pref || ! is_array($pref->selected_camera_ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $pref->selected_camera_ids),
            fn (int $id): bool => $id > 0
        )));
    }

    /**
     * @param  list<int>  $orderedIds
     * @return list<Camera>
     */
    private function fetchCamerasByOrderedIds(array $orderedIds, ?Request $filterRequest = null): array
    {
        if ($orderedIds === []) {
            return [];
        }

        $foundById = collect();
        foreach (array_chunk($orderedIds, 500) as $chunk) {
            $query = $filterRequest !== null
                ? $this->buildFilteredQuery($filterRequest, true)
                : Camera::query();

            $chunkRows = $query
                ->withCount('incidents')
                ->whereIn('id', $chunk)
                ->get();

            foreach ($chunkRows as $row) {
                $foundById->put($row->id, $row);
            }
        }

        $ordered = [];
        foreach ($orderedIds as $camId) {
            if ($foundById->has($camId)) {
                $ordered[] = $foundById->get($camId);
            }
        }

        return $ordered;
    }

    /**
     * @param  list<int>  $orderedIds
     * @return list<array<string, mixed>>
     */
    private function fetchSerializedCamerasByOrderedIds(array $orderedIds): array
    {
        return array_map(
            fn (Camera $cam): array => $this->serializeCamera($cam),
            $this->fetchCamerasByOrderedIds($orderedIds)
        );
    }

    private function buildFilteredQuery(Request $request, bool $ignoreCategory = false): Builder
    {
        $query = Camera::query();

        $category = $ignoreCategory ? '' : $request->string('category')->toString();
        if ($category === 'Publik' || $category === 'Kantor') {
            $query->where('category', $category);
        } elseif ($category === 'Favorit') {
            $query->where('is_pinned', true);
        } elseif ($category === 'Sekitar Monas') {
            $query->where(function ($sub): void {
                $sub->where('region', 'Sekitar Monas')
                    ->orWhere('name', 'like', '%Monas%')
                    ->orWhere('location', 'like', '%Monas%');
            });
        } elseif ($category === 'Sekitar Bundaran HI' || $category === 'Thamrin') {
            $query->where(function ($sub): void {
                $sub->whereIn('region', ['Thamrin', 'Sekitar Bundaran HI'])
                    ->orWhere(function ($jakarta): void {
                        $jakarta->where('region', 'DKI Jakarta')
                            ->where(function ($keyword): void {
                                $keyword->where('name', 'like', '%Thamrin%')
                                    ->orWhere('location', 'like', '%Thamrin%')
                                    ->orWhere('name', 'like', '%Bundaran HI%')
                                    ->orWhere('location', 'like', '%Bundaran HI%');
                            });
                    });
            });
        } elseif ($category === 'Sekitar DPR MPR') {
            $query->where(function ($sub): void {
                $sub->where('region', 'Sekitar DPR MPR')
                    ->orWhere('name', 'like', '%DPR%')
                    ->orWhere('location', 'like', '%DPR%')
                    ->orWhere('name', 'like', '%MPR%')
                    ->orWhere('location', 'like', '%MPR%');
            });
        }

        $portal = $request->string('source_portal')->toString();
        if ($portal !== '' && $portal !== 'ALL') {
            $query->where(function ($sub) use ($portal): void {
                $sub->where('source_portal', $portal)
                    ->orWhere('backup_urls', 'like', '%"source_portal":"'.$portal.'"%');
            });
        }

        $region = $request->string('region')->toString();
        if ($region !== '' && $region !== 'ALL') {
            $query->where('region', $region);
        }

        $country = $request->string('country')->toString();
        if ($country === 'Indonesia') {
            $query->where(function ($sub): void {
                $sub->whereNotIn('region', self::FOREIGN_REGIONS)->orWhereNull('region');
            });
        } elseif ($country === 'Amerika Serikat') {
            $query->where('region', 'like', 'Amerika Serikat%');
        } elseif ($country === 'Inggris') {
            $query->where('region', 'Inggris (London)');
        } elseif ($country === 'Malaysia') {
            $query->where('region', 'Malaysia (Kuala Lumpur)');
        } elseif (in_array($country, [
            'Kanada',
            'Spanyol',
            'Islandia',
            'Hong Kong',
            'Selandia Baru',
            'Finlandia',
            'Norwegia',
            'Singapura',
            'Jepang',
            'Korea Selatan',
            'Taiwan',
            'Australia',
            'Arab Saudi',
            'Italia',
        ], true)) {
            $query->where('region', $country);
        }

        $status = $request->string('status')->toString();
        if ($status === 'Online' || $status === 'Offline') {
            $query->where('status', $status);
        }

        $search = trim($request->string('q')->toString());
        if ($search !== '') {
            $query->where(function ($sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('camera_code', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%")
                    ->orWhere('region', 'like', "%{$search}%")
                    ->orWhere('source_portal', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function applyValidGpsFilter(Builder $query): Builder
    {
        return $query
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->where(function (Builder $sub): void {
                $sub->where('latitude', '!=', 0)
                    ->orWhere('longitude', '!=', 0);
            });
    }

    private function hasValidGps(Camera $camera): bool
    {
        if ($camera->latitude === null || $camera->longitude === null) {
            return false;
        }

        return (float) $camera->latitude !== 0.0 || (float) $camera->longitude !== 0.0;
    }

    /**
     * @return array{south: float, west: float, north: float, east: float}|null
     */
    private function extractBoundingBox(Request $request): ?array
    {
        $south = $request->input('south');
        $west = $request->input('west');
        $north = $request->input('north');
        $east = $request->input('east');

        if (! is_numeric($south) || ! is_numeric($west) || ! is_numeric($north) || ! is_numeric($east)) {
            return null;
        }

        $s = max(-90.0, min(90.0, (float) $south));
        $n = max(-90.0, min(90.0, (float) $north));
        $w = max(-180.0, min(180.0, (float) $west));
        $e = max(-180.0, min(180.0, (float) $east));

        if ($s > $n) {
            [$s, $n] = [$n, $s];
        }

        return [
            'south' => $s,
            'west' => $w,
            'north' => $n,
            'east' => $e,
        ];
    }

    /**
     * @param  array{south: float, west: float, north: float, east: float}  $bbox
     */
    private function isWithinBoundingBox(float $lat, float $lng, array $bbox): bool
    {
        if ($lat < $bbox['south'] || $lat > $bbox['north']) {
            return false;
        }

        if ($bbox['west'] <= $bbox['east']) {
            return $lng >= $bbox['west'] && $lng <= $bbox['east'];
        }

        return $lng >= $bbox['west'] || $lng <= $bbox['east'];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Camera>  $cameras
     * @return array{min_lat: float, max_lat: float, min_lng: float, max_lng: float}|null
     */
    private function computeBoundsFromCollection(\Illuminate\Support\Collection $cameras): ?array
    {
        if ($cameras->isEmpty()) {
            return null;
        }

        return [
            'min_lat' => (float) $cameras->min('latitude'),
            'max_lat' => (float) $cameras->max('latitude'),
            'min_lng' => (float) $cameras->min('longitude'),
            'max_lng' => (float) $cameras->max('longitude'),
        ];
    }

    private function serializeMapPoint(Camera $cam): array
    {
        return [
            'id' => $cam->id,
            'camera_code' => $cam->camera_code,
            'name' => $cam->name,
            'category' => $cam->category,
            'region' => $cam->region,
            'source_portal' => $cam->source_portal,
            'stream_type' => $cam->stream_type,
            'stream_url' => $cam->stream_url,
            'resolved_stream_url' => $cam->resolved_stream_url,
            'proxy_url' => route('proxy.stream', ['camera' => $cam->id]),
            'backup_urls' => $cam->backup_urls ?? [],
            'use_proxy' => $cam->use_proxy,
            'latitude' => $cam->latitude,
            'longitude' => $cam->longitude,
            'location' => $cam->location,
            'status' => $cam->status,
            'is_pinned' => (bool) $cam->is_pinned,
        ];
    }

    private function serializeCamera(Camera $cam): array
    {
        return [
            'id' => $cam->id,
            'camera_code' => $cam->camera_code,
            'name' => $cam->name,
            'category' => $cam->category,
            'region' => $cam->region,
            'source_portal' => $cam->source_portal,
            'stream_type' => $cam->stream_type,
            'stream_url' => $cam->stream_url,
            'resolved_stream_url' => $cam->resolved_stream_url,
            'proxy_url' => route('proxy.stream', ['camera' => $cam->id]),
            'backup_urls' => $cam->backup_urls ?? [],
            'use_proxy' => $cam->use_proxy,
            'latitude' => $cam->latitude,
            'longitude' => $cam->longitude,
            'location' => $cam->location,
            'status' => $cam->status,
            'is_pinned' => (bool) $cam->is_pinned,
            'incidents_count' => (int) ($cam->incidents_count ?? 0),
            'last_checked_at' => $cam->last_checked_at?->diffForHumans(),
        ];
    }
}
