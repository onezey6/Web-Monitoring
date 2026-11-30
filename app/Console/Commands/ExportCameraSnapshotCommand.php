<?php

namespace App\Console\Commands;

use App\Models\Camera;
use Illuminate\Console\Command;

class ExportCameraSnapshotCommand extends Command
{
    protected $signature = 'cctv:export-snapshot {--path=database/data/cameras_snapshot.json.gz}';

    protected $description = 'Export seluruh data kamera ke snapshot JSON terkompresi untuk sinkronisasi GitHub';

    public function handle(): int
    {
        $relativePath = (string) $this->option('path');
        $fullPath = base_path($relativePath);
        $dir = dirname($fullPath);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $cameras = Camera::query()
            ->orderBy('id')
            ->get([
                'camera_code',
                'fingerprint',
                'name',
                'normalized_name',
                'category',
                'region',
                'source_portal',
                'stream_type',
                'stream_url',
                'backup_urls',
                'use_proxy',
                'latitude',
                'longitude',
                'location',
                'status',
                'is_pinned',
            ])
            ->map(fn (Camera $c): array => [
                'camera_code' => $c->camera_code,
                'fingerprint' => $c->fingerprint,
                'name' => $c->name,
                'normalized_name' => $c->normalized_name,
                'category' => $c->category,
                'region' => $c->region,
                'source_portal' => $c->source_portal,
                'stream_type' => $c->stream_type,
                'stream_url' => $c->stream_url,
                'backup_urls' => $c->backup_urls ?? [],
                'use_proxy' => (bool) $c->use_proxy,
                'latitude' => $c->latitude,
                'longitude' => $c->longitude,
                'location' => $c->location,
                'status' => $c->status,
                'is_pinned' => (bool) $c->is_pinned,
            ])
            ->values()
            ->all();

        $json = json_encode([
            'count' => count($cameras),
            'cameras' => $cameras,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (file_exists($fullPath)) {
            $existingRaw = @gzdecode((string) file_get_contents($fullPath));
            if ($existingRaw === $json) {
                $this->info('Snapshot kamera sudah sama (tidak ada perubahan data).');

                return self::SUCCESS;
            }
        }

        $compressed = gzencode((string) $json, 6);
        file_put_contents($fullPath, $compressed);

        $this->info('Snapshot kamera berhasil diekspor: ' . count($cameras) . " kamera -> {$relativePath}");

        return self::SUCCESS;
    }
}
