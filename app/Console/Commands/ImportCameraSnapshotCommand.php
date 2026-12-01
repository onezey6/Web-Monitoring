<?php

namespace App\Console\Commands;

use App\Models\Camera;
use App\Services\CameraCodeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ImportCameraSnapshotCommand extends Command
{
    protected $signature = 'cctv:import-snapshot {--path=database/data/cameras_snapshot.json.gz}';

    protected $description = 'Impor / sinkronkan snapshot data kamera ke database lokal secara non-destruktif';

    public function handle(CameraCodeService $codeService): int
    {
        $relativePath = (string) $this->option('path');
        $fullPath = base_path($relativePath);

        if (! file_exists($fullPath)) {
            $this->warn("Snapshot tidak ditemukan: {$relativePath}");

            return self::SUCCESS;
        }

        $raw = file_get_contents($fullPath);
        $decodedJson = gzdecode((string) $raw);
        $payload = json_decode((string) $decodedJson, true);
        $rows = is_array($payload['cameras'] ?? null) ? $payload['cameras'] : [];

        if ($rows === []) {
            $this->info('Snapshot kosong, tidak ada kamera yang diimpor.');

            return self::SUCCESS;
        }

        $created = 0;
        $updated = 0;

        DB::transaction(function () use ($rows, $codeService, &$created, &$updated): void {
            foreach ($rows as $row) {
                if (empty($row['fingerprint']) || empty($row['camera_code'])) {
                    continue;
                }

                $existing = Camera::query()
                    ->where('fingerprint', $row['fingerprint'])
                    ->first();

                $desiredCode = (string) $row['camera_code'];
                $codeCollision = Camera::query()
                    ->where('camera_code', $desiredCode)
                    ->when($existing !== null, fn ($q) => $q->where('id', '!=', $existing->id))
                    ->exists();

                $resolvedCode = $existing !== null
                    ? ($codeCollision ? $existing->camera_code : $desiredCode)
                    : ($codeCollision ? $codeService->generateNextCode() : $desiredCode);

                $attributes = [
                    'camera_code' => $resolvedCode,
                    'fingerprint' => $row['fingerprint'],
                    'name' => $row['name'],
                    'normalized_name' => $row['normalized_name'] ?? '',
                    'category' => $row['category'] ?? 'Publik',
                    'region' => $row['region'] ?? null,
                    'source_portal' => $row['source_portal'] ?? 'Manual',
                    'stream_type' => $row['stream_type'] ?? 'HLS',
                    'stream_url' => $row['stream_url'] ?? '',
                    'backup_urls' => $row['backup_urls'] ?? [],
                    'use_proxy' => (bool) ($row['use_proxy'] ?? false),
                    'latitude' => $row['latitude'] ?? null,
                    'longitude' => $row['longitude'] ?? null,
                    'location' => $row['location'] ?? '',
                    'status' => $row['status'] ?? 'Online',
                    'is_pinned' => (bool) ($row['is_pinned'] ?? false),
                ];

                if ($existing) {
                    $existing->update($attributes);
                    $updated++;
                } else {
                    Camera::create($attributes);
                    $created++;
                }
            }
        });

        Cache::forget('cctv:kpi_summary');
        $this->info("Snapshot kamera selesai disinkronkan: {$created} baru, {$updated} diperbarui.");

        return self::SUCCESS;
    }
}
