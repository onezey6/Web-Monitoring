<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $path = base_path('database/data/cameras_snapshot.json.gz');
        if (! file_exists($path)) {
            return;
        }

        $decoded = json_decode((string) gzdecode((string) file_get_contents($path)), true);
        $rows = is_array($decoded['cameras'] ?? null) ? $decoded['cameras'] : [];
        if ($rows === []) {
            return;
        }

        $validFingerprints = [];
        foreach ($rows as $row) {
            if (! empty($row['fingerprint'])) {
                $validFingerprints[$row['fingerprint']] = true;
            }
        }

        if ($validFingerprints === []) {
            return;
        }

        $existing = DB::table('cameras')->select(['id', 'fingerprint', 'source_portal'])->get();
        $deleteIds = [];
        foreach ($existing as $cam) {
            if ($cam->source_portal === 'Manual') {
                continue;
            }
            if (! isset($validFingerprints[$cam->fingerprint])) {
                $deleteIds[] = (int) $cam->id;
            }
        }

        foreach (array_chunk($deleteIds, 200) as $chunk) {
            DB::table('cameras')->whereIn('id', $chunk)->delete();
        }

        Cache::forget('cctv:kpi_summary');
    }

    public function down(): void
    {
        // Non-destructive cleanup
    }
};
