<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('cameras')
            ->where('status', 'Offline')
            ->update([
                'status' => 'Online',
                'updated_at' => now(),
            ]);

        Cache::forget('cctv:kpi_summary');
    }

    public function down(): void
    {
        // Non-destructive status restoration
    }
};
