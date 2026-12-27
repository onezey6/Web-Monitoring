<?php

namespace App\Http\Controllers;

use App\Models\Drone;
use App\Models\DroneLog;
use App\Models\DroneReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DroneReportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = DroneReport::query()
            ->with(['drone:id,drone_code,name,drone_model', 'user:id,name'])
            ->latest('id');

        $droneId = $request->query('drone_id');
        if (is_numeric($droneId)) {
            $query->where('drone_id', (int) $droneId);
        }

        $reports = $query->limit(50)->get()->map(fn (DroneReport $report): array => $this->serializeReport($report))->values();

        return response()->json(['data' => $reports]);
    }

    public function store(Request $request, Drone $drone): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'situation_status' => ['required', 'string', Rule::in(DroneReport::SITUATION_STATUSES)],
            'sector_mission' => ['nullable', 'string', 'max:160'],
            'pilot_name' => ['nullable', 'string', 'max:120'],
            'people_current' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'people_peak' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'people_avg' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'vehicles_current' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'vehicles_peak' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'hotspots_peak' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'crowd_alerts_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'ai_mode' => ['nullable', 'string', Rule::in(['object', 'thermal'])],
            'monitoring_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'summary_narrative' => ['required', 'string', 'max:4000'],
            'recommendations' => ['nullable', 'string', 'max:2000'],
            'snapshots' => ['nullable', 'array', 'max:4'],
            'snapshots.*' => ['string', 'max:2500000'],
        ]);

        $reportNumber = DroneReport::generateReportNumber($drone->drone_code);
        $savedPaths = [];

        foreach (($validated['snapshots'] ?? []) as $index => $dataUri) {
            $stored = $this->storeBase64Snapshot($dataUri, $reportNumber, (int) $index);
            if ($stored !== null) {
                $savedPaths[] = $stored;
            }
        }

        $sector = trim((string) ($validated['sector_mission'] ?? '')) ?: $drone->sector_mission;
        $pilot = trim((string) ($validated['pilot_name'] ?? '')) ?: $drone->pilot_name;

        $report = DroneReport::query()->create([
            'report_number' => $reportNumber,
            'drone_id' => $drone->id,
            'user_id' => $request->user()?->id,
            'title' => trim((string) $validated['title']),
            'situation_status' => (string) $validated['situation_status'],
            'pilot_name' => $pilot,
            'sector_mission' => $sector,
            'latitude' => $drone->latitude,
            'longitude' => $drone->longitude,
            'people_current' => (int) ($validated['people_current'] ?? 0),
            'people_peak' => (int) ($validated['people_peak'] ?? 0),
            'people_avg' => round((float) ($validated['people_avg'] ?? 0), 1),
            'vehicles_current' => (int) ($validated['vehicles_current'] ?? 0),
            'vehicles_peak' => (int) ($validated['vehicles_peak'] ?? 0),
            'hotspots_peak' => (int) ($validated['hotspots_peak'] ?? 0),
            'crowd_alerts_count' => (int) ($validated['crowd_alerts_count'] ?? 0),
            'ai_mode' => (string) ($validated['ai_mode'] ?? 'object'),
            'monitoring_duration_seconds' => (int) ($validated['monitoring_duration_seconds'] ?? 0),
            'summary_narrative' => trim((string) $validated['summary_narrative']),
            'recommendations' => trim((string) ($validated['recommendations'] ?? '')) ?: null,
            'snapshot_paths' => $savedPaths,
            'observed_at' => now(),
        ]);

        // Cross-reference into drone_logs for unified audit & CSV export
        $severity = match ($report->situation_status) {
            'DARURAT' => 'critical',
            'SIAGA_PADAT', 'RAMAI_TERKENDALI' => 'warning',
            default => 'info',
        };

        DroneLog::query()->create([
            'drone_id' => $drone->id,
            'user_id' => $request->user()?->id,
            'log_type' => 'incident',
            'severity' => $severity,
            'pilot_name' => $pilot,
            'sector_mission' => $sector,
            'note' => "[{$report->report_number}] {$report->title} — Puncak: {$report->people_peak} orang, {$report->vehicles_peak} kendaraan. {$report->summary_narrative}",
            'started_at' => now(),
            'ended_at' => now(),
            'duration_seconds' => $report->monitoring_duration_seconds,
        ]);

        return response()->json([
            'message' => "Laporan situasi {$report->report_number} berhasil disimpan.",
            'report' => $this->serializeReport($report->load(['drone:id,drone_code,name,drone_model', 'user:id,name'])),
        ], 201);
    }

    public function print(DroneReport $report): View
    {
        $report->load(['drone', 'user']);

        $evidenceUrls = [];
        foreach (($report->snapshot_paths ?? []) as $index => $path) {
            if (is_string($path) && Storage::disk('local')->exists($path)) {
                $evidenceUrls[] = route('drone.reports.evidence', ['report' => $report->id, 'index' => $index]);
            }
        }

        return view('drone.report-print', [
            'report' => $report,
            'evidenceUrls' => $evidenceUrls,
        ]);
    }

    public function evidence(DroneReport $report, int $index): BinaryFileResponse|Response
    {
        $paths = $report->snapshot_paths ?? [];
        if (! isset($paths[$index]) || ! is_string($paths[$index])) {
            return response('Lampiran tidak ditemukan.', 404);
        }

        $relativePath = $paths[$index];
        if (! Storage::disk('local')->exists($relativePath)) {
            return response('File lampiran tidak tersedia.', 404);
        }

        return response()->file(Storage::disk('local')->path($relativePath), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function destroy(DroneReport $report): JsonResponse
    {
        foreach (($report->snapshot_paths ?? []) as $path) {
            if (is_string($path) && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }

        $number = $report->report_number;
        $report->delete();

        return response()->json([
            'message' => "Laporan {$number} berhasil dihapus.",
        ]);
    }

    private function storeBase64Snapshot(string $dataUri, string $reportNumber, int $index): ?string
    {
        if (preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/is', trim($dataUri), $matches) !== 1) {
            return null;
        }

        $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) < 100 || strlen($binary) > 2_000_000) {
            return null;
        }

        $safeNum = Str::slug($reportNumber);
        $path = "drone-reports/{$safeNum}_".($index + 1).".{$ext}";
        Storage::disk('local')->put($path, $binary);

        return $path;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeReport(DroneReport $report): array
    {
        $evidenceUrls = [];
        foreach (($report->snapshot_paths ?? []) as $idx => $path) {
            if (is_string($path)) {
                $evidenceUrls[] = route('drone.reports.evidence', ['report' => $report->id, 'index' => $idx]);
            }
        }

        return [
            'id' => $report->id,
            'report_number' => $report->report_number,
            'drone_id' => $report->drone_id,
            'drone_code' => $report->drone?->drone_code ?? '-',
            'drone_name' => $report->drone?->name ?? 'Unit Drone',
            'drone_model' => $report->drone?->drone_model ?? '-',
            'title' => $report->title,
            'situation_status' => $report->situation_status,
            'pilot_name' => $report->pilot_name,
            'sector_mission' => $report->sector_mission,
            'latitude' => $report->latitude,
            'longitude' => $report->longitude,
            'people_current' => $report->people_current,
            'people_peak' => $report->people_peak,
            'people_avg' => $report->people_avg,
            'vehicles_current' => $report->vehicles_current,
            'vehicles_peak' => $report->vehicles_peak,
            'hotspots_peak' => $report->hotspots_peak,
            'crowd_alerts_count' => $report->crowd_alerts_count,
            'ai_mode' => $report->ai_mode,
            'monitoring_duration_seconds' => $report->monitoring_duration_seconds,
            'summary_narrative' => $report->summary_narrative,
            'recommendations' => $report->recommendations,
            'evidence_count' => count($evidenceUrls),
            'evidence_urls' => $evidenceUrls,
            'print_url' => route('drone.reports.print', ['report' => $report->id]),
            'recorded_by' => $report->user?->name ?? 'Operator',
            'observed_at' => $report->observed_at?->toIso8601String(),
        ];
    }
}
