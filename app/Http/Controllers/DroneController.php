<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDroneRequest;
use App\Http\Requests\UpdateDroneRequest;
use App\Models\Drone;
use App\Models\DroneLog;
use App\Models\DroneShareLink;
use App\Models\UserPreference;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DroneController extends Controller
{
    public function portal(Request $request): View
    {
        $preference = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        return view('drone.index', [
            'preference' => $preference,
            'isAdmin' => $request->user()->isAdmin(),
            'nextCode' => Drone::generateNextCode(),
            'droneConfig' => [
                'rtmp_host' => (string) config('cctv.drone.rtmp_host', '100.11.3.55'),
                'rtmp_port' => (int) config('cctv.drone.rtmp_port', 1935),
                'rtmp_app' => (string) config('cctv.drone.rtmp_app', 'drone'),
                'hls_base_url' => (string) config('cctv.drone.hls_base_url', 'http://100.11.3.55:8888'),
                'webrtc_base_url' => (string) config('cctv.drone.webrtc_base_url', 'http://100.11.3.55:8889'),
            ],
        ]);
    }

    public function simulator(Request $request): View
    {
        $preference = UserPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['active_theme' => 'dark', 'default_grid' => '4x4']
        );

        return view('drone.simulator', [
            'preference' => $preference,
            'isAdmin' => $request->user()->isAdmin(),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Drone::query();

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('drone_code', 'like', "%{$search}%")
                    ->orWhere('drone_model', 'like', "%{$search}%")
                    ->orWhere('pilot_name', 'like', "%{$search}%")
                    ->orWhere('sector_mission', 'like', "%{$search}%");
            });
        }

        $status = trim((string) $request->query('status', 'ALL'));
        if ($status !== '' && $status !== 'ALL' && in_array($status, Drone::STATUSES, true)) {
            $query->where('status', $status);
        }

        $drones = $query
            ->orderByRaw("CASE status WHEN 'Live' THEN 0 WHEN 'Standby' THEN 1 ELSE 2 END")
            ->orderBy('drone_code')
            ->get()
            ->map(fn (Drone $drone): array => $this->serializeDrone($drone))
            ->values();

        $allCounts = Drone::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $live = (int) ($allCounts['Live'] ?? 0);
        $standby = (int) ($allCounts['Standby'] ?? 0);
        $offline = (int) ($allCounts['Offline'] ?? 0);

        return response()->json([
            'data' => $drones,
            'kpi' => [
                'total' => $live + $standby + $offline,
                'live' => $live,
                'standby' => $standby,
                'offline' => $offline,
            ],
            'next_code' => Drone::generateNextCode(),
        ]);
    }

    public function store(StoreDroneRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $code = Drone::generateNextCode();
        $streamMode = (string) $validated['stream_mode'];
        $status = (string) ($validated['status'] ?? 'Standby');

        $drone = Drone::query()->create([
            'drone_code' => $code,
            'name' => trim((string) $validated['name']),
            'drone_model' => trim((string) ($validated['drone_model'] ?? '')) ?: 'DJI Mavic 2 Enterprise',
            'pilot_name' => trim((string) ($validated['pilot_name'] ?? '')) ?: null,
            'sector_mission' => trim((string) ($validated['sector_mission'] ?? '')) ?: null,
            'stream_mode' => $streamMode,
            'stream_key' => Drone::generateStreamKey($code),
            'custom_stream_url' => $streamMode === 'RTMP_INGEST'
                ? null
                : trim((string) ($validated['custom_stream_url'] ?? '')),
            'use_proxy' => array_key_exists('use_proxy', $validated)
                ? (bool) $validated['use_proxy']
                : in_array($streamMode, ['RTMP_INGEST', 'HLS'], true),
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'status' => $status,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'last_live_at' => $status === 'Live' ? now() : null,
        ]);

        return response()->json([
            'message' => "Unit drone {$drone->drone_code} berhasil ditambahkan.",
            'drone' => $this->serializeDrone($drone),
            'next_code' => Drone::generateNextCode(),
        ], 201);
    }

    public function update(UpdateDroneRequest $request, Drone $drone): JsonResponse
    {
        $validated = $request->validated();
        $streamMode = (string) $validated['stream_mode'];
        $nextStatus = (string) ($validated['status'] ?? $drone->status);

        $previousStatus = $drone->status;
        $drone->update([
            'name' => trim((string) $validated['name']),
            'drone_model' => trim((string) ($validated['drone_model'] ?? '')) ?: 'DJI Mavic 2 Enterprise',
            'pilot_name' => trim((string) ($validated['pilot_name'] ?? '')) ?: null,
            'sector_mission' => trim((string) ($validated['sector_mission'] ?? '')) ?: null,
            'stream_mode' => $streamMode,
            'custom_stream_url' => $streamMode === 'RTMP_INGEST'
                ? null
                : trim((string) ($validated['custom_stream_url'] ?? '')),
            'use_proxy' => array_key_exists('use_proxy', $validated)
                ? (bool) $validated['use_proxy']
                : $drone->use_proxy,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'status' => $nextStatus,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'last_live_at' => $nextStatus === 'Live' ? now() : $drone->last_live_at,
        ]);

        if ($previousStatus !== 'Live' && $nextStatus === 'Live') {
            $this->openFlightSession($drone, $request->user()?->id);
        } elseif ($previousStatus === 'Live' && $nextStatus !== 'Live') {
            $this->closeFlightSession($drone);
        }

        return response()->json([
            'message' => "Unit drone {$drone->drone_code} berhasil diperbarui.",
            'drone' => $this->serializeDrone($drone->fresh()),
        ]);
    }

    public function toggleStatus(Request $request, Drone $drone): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(Drone::STATUSES)],
        ]);

        $previousStatus = $drone->status;
        $nextStatus = (string) $validated['status'];
        $drone->update([
            'status' => $nextStatus,
            'last_live_at' => $nextStatus === 'Live' ? now() : $drone->last_live_at,
        ]);

        if ($previousStatus !== 'Live' && $nextStatus === 'Live') {
            $this->openFlightSession($drone, $request->user()?->id);
        } elseif ($previousStatus === 'Live' && $nextStatus !== 'Live') {
            $this->closeFlightSession($drone);
        }

        return response()->json([
            'message' => "Status {$drone->drone_code} diubah ke {$nextStatus}.",
            'drone' => $this->serializeDrone($drone->fresh()),
        ]);
    }

    public function regenerateKey(Drone $drone): JsonResponse
    {
        $drone->update([
            'stream_key' => Drone::generateStreamKey($drone->drone_code),
        ]);

        return response()->json([
            'message' => "Stream key RTMP baru untuk {$drone->drone_code} berhasil dibuat.",
            'drone' => $this->serializeDrone($drone->fresh()),
        ]);
    }

    public function destroy(Drone $drone): JsonResponse
    {
        $code = $drone->drone_code;
        $drone->delete();

        return response()->json([
            'message' => "Unit drone {$code} berhasil dihapus.",
            'next_code' => Drone::generateNextCode(),
        ]);
    }

    /**
     * Probe whether the drone's HLS stream endpoint is currently active/reachable.
     */
    public function probe(Drone $drone): JsonResponse
    {
        if (in_array($drone->stream_mode, ['YOUTUBE_EMBED', 'WEBRTC'], true)) {
            return response()->json([
                'reachable' => true,
                'http_status' => 200,
                'message' => 'Mode embed/WebRTC siap diputar langsung di player.',
                'drone' => $this->serializeDrone($drone),
            ]);
        }

        $targetUrl = $drone->stream_mode === 'RTMP_INGEST'
            ? $drone->signed_hls_playback_url
            : $drone->resolved_playback_url;
        $reachable = false;
        $httpStatus = null;

        try {
            $response = Http::connectTimeout(2)
                ->timeout(4)
                ->withOptions(['verify' => false])
                ->get($targetUrl);

            $httpStatus = $response->status();
            $reachable = $response->successful()
                && (str_contains($response->body(), '#EXTM3U') || str_contains(strtolower((string) $response->header('Content-Type')), 'mpegurl'));
        } catch (Throwable) {
            $reachable = false;
        }

        if ($reachable && $drone->status !== 'Live') {
            $drone->update([
                'status' => 'Live',
                'last_live_at' => now(),
            ]);
            $this->openFlightSession($drone);
            $drone = $drone->fresh();
        } elseif (! $reachable && $drone->status === 'Live') {
            $drone->update([
                'status' => 'Standby',
            ]);
            $this->closeFlightSession($drone);
            $drone = $drone->fresh();
        }

        return response()->json([
            'reachable' => $reachable,
            'http_status' => $httpStatus,
            'message' => $reachable
                ? "Sinyal live {$drone->drone_code} terdeteksi aktif."
                : "Belum ada sinyal RTMP/HLS masuk untuk {$drone->drone_code}. Pastikan DJI Pilot sudah menekan Start Live.",
            'drone' => $this->serializeDrone($drone),
        ]);
    }

    /**
     * Synchronize all RTMP_INGEST drones against MediaMTX in parallel so the dashboard
     * reflects active live streams and standby transitions automatically in real time.
     */
    public function syncLive(Request $request): JsonResponse
    {
        $rtmpDrones = Drone::query()
            ->where('stream_mode', 'RTMP_INGEST')
            ->get();

        $newlyLiveIds = [];
        $newlyStandbyIds = [];

        if ($rtmpDrones->isNotEmpty()) {
            $readyKeys = $this->fetchReadyKeysFromMediaMtxApi();

            if ($readyKeys !== null) {
                foreach ($rtmpDrones as $drone) {
                    $reachable = in_array($drone->stream_key, $readyKeys, true);

                    if ($reachable && $drone->status !== 'Live') {
                        $drone->update([
                            'status' => 'Live',
                            'last_live_at' => now(),
                        ]);
                        $this->openFlightSession($drone);
                        $newlyLiveIds[] = $drone->id;
                    } elseif (! $reachable && $drone->status === 'Live') {
                        $drone->update([
                            'status' => 'Standby',
                        ]);
                        $this->closeFlightSession($drone);
                        $newlyStandbyIds[] = $drone->id;
                    }
                }
            } else {
                $responses = Http::pool(function (Pool $pool) use ($rtmpDrones): void {
                    foreach ($rtmpDrones as $drone) {
                        $pool->as((string) $drone->id)
                            ->connectTimeout(1.5)
                            ->timeout(2.5)
                            ->withOptions(['verify' => false])
                            ->get($drone->signed_hls_playback_url);
                    }
                });

                foreach ($rtmpDrones as $drone) {
                    $response = $responses[(string) $drone->id] ?? null;
                    $reachable = $response instanceof Response
                        && $response->successful()
                        && (
                            str_contains($response->body(), '#EXTM3U')
                            || str_contains(strtolower((string) $response->header('Content-Type')), 'mpegurl')
                        );

                    if ($reachable && $drone->status !== 'Live') {
                        $drone->update([
                            'status' => 'Live',
                            'last_live_at' => now(),
                        ]);
                        $this->openFlightSession($drone);
                        $newlyLiveIds[] = $drone->id;
                    } elseif (! $reachable && $drone->status === 'Live') {
                        $drone->update([
                            'status' => 'Standby',
                        ]);
                        $this->closeFlightSession($drone);
                        $newlyStandbyIds[] = $drone->id;
                    }
                }
            }
        }

        $query = Drone::query();
        $search = trim((string) $request->input('search', ''));
        if ($search !== '') {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('drone_code', 'like', "%{$search}%")
                    ->orWhere('drone_model', 'like', "%{$search}%")
                    ->orWhere('pilot_name', 'like', "%{$search}%")
                    ->orWhere('sector_mission', 'like', "%{$search}%");
            });
        }

        $status = trim((string) $request->input('status', 'ALL'));
        if ($status !== '' && $status !== 'ALL' && in_array($status, Drone::STATUSES, true)) {
            $query->where('status', $status);
        }

        $drones = $query
            ->orderByRaw("CASE status WHEN 'Live' THEN 0 WHEN 'Standby' THEN 1 ELSE 2 END")
            ->orderBy('drone_code')
            ->get()
            ->map(fn (Drone $drone): array => $this->serializeDrone($drone))
            ->values();

        $allCounts = Drone::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $live = (int) ($allCounts['Live'] ?? 0);
        $standby = (int) ($allCounts['Standby'] ?? 0);
        $offline = (int) ($allCounts['Offline'] ?? 0);

        return response()->json([
            'data' => $drones,
            'kpi' => [
                'total' => $live + $standby + $offline,
                'live' => $live,
                'standby' => $standby,
                'offline' => $offline,
            ],
            'changed' => count($newlyLiveIds) > 0 || count($newlyStandbyIds) > 0,
            'newly_live_ids' => $newlyLiveIds,
            'newly_standby_ids' => $newlyStandbyIds,
        ]);
    }

    /**
     * List recent flight sessions and aerial incident/finding logs across all drones.
     */
    public function logs(Request $request): JsonResponse
    {
        $query = DroneLog::query()
            ->with(['drone:id,drone_code,name,drone_model', 'user:id,name'])
            ->latest('id');

        $droneId = $request->query('drone_id');
        if (is_numeric($droneId)) {
            $query->where('drone_id', (int) $droneId);
        }

        $logType = trim((string) $request->query('log_type', ''));
        if ($logType !== '' && in_array($logType, DroneLog::TYPES, true)) {
            $query->where('log_type', $logType);
        }

        $logs = $query->limit(60)->get()->map(function (DroneLog $log): array {
            $duration = $log->duration_seconds;
            if ($log->log_type === 'flight_session' && $log->ended_at === null && $log->started_at !== null) {
                $duration = max(1, (int) $log->started_at->diffInSeconds(now()));
            }

            return [
                'id' => $log->id,
                'drone_id' => $log->drone_id,
                'drone_code' => $log->drone?->drone_code ?? '-',
                'drone_name' => $log->drone?->name ?? 'Unit Terhapus',
                'log_type' => $log->log_type,
                'severity' => $log->severity,
                'pilot_name' => $log->pilot_name,
                'sector_mission' => $log->sector_mission,
                'note' => $log->note,
                'recorded_by' => $log->user?->name ?? 'Sistem Auto-Sync',
                'started_at' => $log->started_at?->toIso8601String(),
                'ended_at' => $log->ended_at?->toIso8601String(),
                'duration_seconds' => $duration,
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        })->values();

        return response()->json(['data' => $logs]);
    }

    /**
     * Record an aerial observation or incident note for a drone unit.
     */
    public function storeLog(Request $request, Drone $drone): JsonResponse
    {
        $validated = $request->validate([
            'severity' => ['required', 'string', Rule::in(DroneLog::SEVERITIES)],
            'note' => ['required', 'string', 'max:1000'],
            'sector_mission' => ['nullable', 'string', 'max:150'],
        ]);

        $log = DroneLog::query()->create([
            'drone_id' => $drone->id,
            'user_id' => $request->user()?->id,
            'log_type' => 'incident',
            'severity' => (string) $validated['severity'],
            'pilot_name' => $drone->pilot_name,
            'sector_mission' => trim((string) ($validated['sector_mission'] ?? '')) ?: $drone->sector_mission,
            'note' => trim((string) $validated['note']),
            'started_at' => now(),
            'ended_at' => now(),
            'duration_seconds' => 0,
        ]);

        return response()->json([
            'message' => "Temuan udara untuk {$drone->drone_code} berhasil dicatat.",
            'log' => $log,
        ], 201);
    }

    /**
     * Export drone flight sessions and incident reports to CSV.
     */
    public function exportLogs(): StreamedResponse
    {
        $filename = 'laporan-operasi-drone-'.now()->format('Ymd_His').'.csv';

        return response()->streamDownload(function (): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'ID',
                'Kode Drone',
                'Nama Unit',
                'Jenis Log',
                'Severity',
                'Pilot',
                'Sektor / Misi',
                'Catatan / Temuan',
                'Mulai (WIB)',
                'Selesai (WIB)',
                'Durasi (Detik)',
                'Pencatat',
            ]);

            $sanitizeCell = static function (?string $val): string {
                $str = (string) ($val ?? '');
                if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
                    return "'".$str;
                }

                return $str;
            };

            DroneLog::query()
                ->with(['drone:id,drone_code,name', 'user:id,name'])
                ->latest('id')
                ->chunk(200, function ($rows) use ($out, $sanitizeCell): void {
                    foreach ($rows as $row) {
                        fputcsv($out, [
                            $row->id,
                            $sanitizeCell($row->drone?->drone_code ?? '-'),
                            $sanitizeCell($row->drone?->name ?? '-'),
                            $row->log_type === 'flight_session' ? 'Sesi Terbang Live' : 'Temuan / Insiden Udara',
                            strtoupper((string) $row->severity),
                            $sanitizeCell($row->pilot_name ?? '-'),
                            $sanitizeCell($row->sector_mission ?? '-'),
                            $sanitizeCell($row->note ?? '-'),
                            $row->started_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? '-',
                            $row->ended_at?->timezone('Asia/Jakarta')->format('Y-m-d H:i:s') ?? 'Masih Live',
                            $row->duration_seconds ?? 0,
                            $sanitizeCell($row->user?->name ?? 'Sistem Auto-Sync'),
                        ]);
                    }
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * List temporary share links for a drone unit.
     */
    public function shareLinks(Drone $drone): JsonResponse
    {
        $links = $drone->shareLinks()
            ->with('creator:id,name')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (DroneShareLink $link): array => $this->serializeShareLink($link))
            ->values();

        return response()->json(['data' => $links]);
    }

    /**
     * Create an expiring guest live view link for a drone unit.
     */
    public function storeShareLink(Request $request, Drone $drone): JsonResponse
    {
        $validated = $request->validate([
            'expires_in_minutes' => ['required', 'integer', 'min:15', 'max:4320'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);

        $link = DroneShareLink::query()->create([
            'drone_id' => $drone->id,
            'created_by' => $request->user()?->id,
            'token' => DroneShareLink::generateToken(),
            'label' => trim((string) ($validated['label'] ?? '')) ?: 'Pantau Sementara '.$drone->drone_code,
            'expires_at' => now()->addMinutes((int) $validated['expires_in_minutes']),
        ]);

        return response()->json([
            'message' => "Link pantau sementara untuk {$drone->drone_code} berhasil dibuat.",
            'link' => $this->serializeShareLink($link->load('creator:id,name')),
        ], 201);
    }

    /**
     * Immediately revoke an active temporary share link.
     */
    public function revokeShareLink(DroneShareLink $shareLink): JsonResponse
    {
        $shareLink->update(['revoked_at' => now()]);

        return response()->json([
            'message' => 'Link pantau sementara berhasil dicabut.',
            'link' => $this->serializeShareLink($shareLink->fresh()->load('creator:id,name')),
        ]);
    }

    private function openFlightSession(Drone $drone, ?int $userId = null): void
    {
        $hasOpenSession = DroneLog::query()
            ->where('drone_id', $drone->id)
            ->where('log_type', 'flight_session')
            ->whereNull('ended_at')
            ->exists();

        if ($hasOpenSession) {
            return;
        }

        DroneLog::query()->create([
            'drone_id' => $drone->id,
            'user_id' => $userId,
            'log_type' => 'flight_session',
            'severity' => 'info',
            'pilot_name' => $drone->pilot_name,
            'sector_mission' => $drone->sector_mission,
            'note' => 'Sesi live stream udara aktif.',
            'started_at' => now(),
        ]);
    }

    private function closeFlightSession(Drone $drone): void
    {
        $openSessions = DroneLog::query()
            ->where('drone_id', $drone->id)
            ->where('log_type', 'flight_session')
            ->whereNull('ended_at')
            ->get();

        foreach ($openSessions as $session) {
            $endedAt = now();
            $duration = $session->started_at !== null
                ? max(1, (int) $session->started_at->diffInSeconds($endedAt))
                : 0;

            $session->update([
                'ended_at' => $endedAt,
                'duration_seconds' => $duration,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeShareLink(DroneShareLink $link): array
    {
        return [
            'id' => $link->id,
            'drone_id' => $link->drone_id,
            'token' => $link->token,
            'label' => $link->label,
            'url' => route('drone.share.show', ['token' => $link->token]),
            'active' => $link->isActive(),
            'views_count' => $link->views_count,
            'created_by' => $link->creator?->name ?? 'Admin',
            'expires_at' => $link->expires_at?->toIso8601String(),
            'revoked_at' => $link->revoked_at?->toIso8601String(),
            'created_at' => $link->created_at?->toIso8601String(),
        ];
    }

    /**
     * Query MediaMTX v3 REST API (/v3/paths/list) in a single fast request when configured.
     *
     * @return array<int, string>|null List of active stream keys, or null to fall back to HLS probing.
     */
    private function fetchReadyKeysFromMediaMtxApi(): ?array
    {
        $apiBase = trim((string) config('cctv.drone.mediamtx_api_url', ''));
        if ($apiBase === '') {
            return null;
        }

        $appPrefix = trim((string) config('cctv.drone.rtmp_app', 'drone'), '/').'/';
        $url = rtrim($apiBase, '/').'/v3/paths/list';

        try {
            $request = Http::connectTimeout(1.5)
                ->timeout(2.5)
                ->withOptions(['verify' => false]);

            $secret = Drone::signingSecret();
            if ($secret !== '') {
                $request = $request->withBasicAuth('api', $secret);
            }

            $response = $request->get($url);
            if (! $response->successful()) {
                return null;
            }

            $items = $response->json('items');
            if (! is_array($items)) {
                return null;
            }

            $readyKeys = [];
            foreach ($items as $item) {
                if (! is_array($item) || empty($item['ready']) || empty($item['name'])) {
                    continue;
                }
                $name = trim((string) $item['name'], '/');
                if (str_starts_with($name, $appPrefix)) {
                    $readyKeys[] = substr($name, strlen($appPrefix));
                }
            }

            return array_values(array_unique($readyKeys));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDrone(Drone $drone): array
    {
        return [
            'id' => $drone->id,
            'drone_code' => $drone->drone_code,
            'name' => $drone->name,
            'drone_model' => $drone->drone_model,
            'pilot_name' => $drone->pilot_name,
            'sector_mission' => $drone->sector_mission,
            'stream_mode' => $drone->stream_mode,
            'stream_key' => $drone->stream_key,
            'custom_stream_url' => $drone->custom_stream_url,
            'use_proxy' => $drone->use_proxy,
            'latitude' => $drone->latitude,
            'longitude' => $drone->longitude,
            'altitude_m' => $drone->altitude_m,
            'heading_deg' => $drone->heading_deg,
            'speed_kmh' => $drone->speed_kmh,
            'battery_pct' => $drone->battery_pct,
            'status' => $drone->status,
            'notes' => $drone->notes,
            'last_live_at' => $drone->last_live_at?->toIso8601String(),
            'gps_updated_at' => $drone->gps_updated_at?->toIso8601String(),
            'rtmp_server_url' => $drone->rtmp_server_url,
            'rtmp_ingest_url' => $drone->rtmp_ingest_url,
            'hls_playback_url' => $drone->hls_playback_url,
            'webrtc_playback_url' => $drone->webrtc_playback_url,
            'webrtc_whep_url' => $drone->signed_webrtc_whep_url,
            'gps_companion_url' => $drone->gps_companion_url,
            'resolved_playback_url' => $drone->resolved_playback_url,
            'proxy_stream_url' => route('proxy.drone.stream', ['drone' => $drone->id]),
        ];
    }
}
