<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDroneRequest;
use App\Http\Requests\UpdateDroneRequest;
use App\Models\Drone;
use App\Models\UserPreference;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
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

        $nextStatus = (string) $validated['status'];
        $drone->update([
            'status' => $nextStatus,
            'last_live_at' => $nextStatus === 'Live' ? now() : $drone->last_live_at,
        ]);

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

        $targetUrl = $drone->resolved_playback_url;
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
            $drone = $drone->fresh();
        } elseif (! $reachable && $drone->status === 'Live') {
            $drone->update([
                'status' => 'Standby',
            ]);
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
            $responses = Http::pool(function (Pool $pool) use ($rtmpDrones): void {
                foreach ($rtmpDrones as $drone) {
                    $pool->as((string) $drone->id)
                        ->connectTimeout(1.5)
                        ->timeout(2.5)
                        ->withOptions(['verify' => false])
                        ->get($drone->hls_playback_url);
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
                    $newlyLiveIds[] = $drone->id;
                } elseif (! $reachable && $drone->status === 'Live') {
                    $drone->update([
                        'status' => 'Standby',
                    ]);
                    $newlyStandbyIds[] = $drone->id;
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
            'status' => $drone->status,
            'notes' => $drone->notes,
            'last_live_at' => $drone->last_live_at?->toIso8601String(),
            'rtmp_server_url' => $drone->rtmp_server_url,
            'rtmp_ingest_url' => $drone->rtmp_ingest_url,
            'hls_playback_url' => $drone->hls_playback_url,
            'webrtc_playback_url' => $drone->webrtc_playback_url,
            'resolved_playback_url' => $drone->resolved_playback_url,
            'proxy_stream_url' => route('proxy.drone.stream', ['drone' => $drone->id]),
        ];
    }
}
