<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drones')) {
            Schema::table('drones', function (Blueprint $table): void {
                if (! Schema::hasColumn('drones', 'altitude_m')) {
                    $table->decimal('altitude_m', 7, 2)->nullable()->after('longitude');
                }
                if (! Schema::hasColumn('drones', 'heading_deg')) {
                    $table->smallInteger('heading_deg')->nullable()->after('altitude_m');
                }
                if (! Schema::hasColumn('drones', 'speed_kmh')) {
                    $table->decimal('speed_kmh', 6, 2)->nullable()->after('heading_deg');
                }
                if (! Schema::hasColumn('drones', 'battery_pct')) {
                    $table->unsignedTinyInteger('battery_pct')->nullable()->after('speed_kmh');
                }
                if (! Schema::hasColumn('drones', 'gps_updated_at')) {
                    $table->timestamp('gps_updated_at')->nullable()->after('last_live_at');
                }
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: keep telemetry columns intact.
    }
};
