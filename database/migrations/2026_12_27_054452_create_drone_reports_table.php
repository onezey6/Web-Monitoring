<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drone_reports')) {
            Schema::create('drone_reports', function (Blueprint $table): void {
                $table->id();
                $table->string('report_number', 60)->unique();
                $table->foreignId('drone_id')->constrained('drones')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('title', 180);
                $table->string('situation_status', 30)->default('KONDUSIF')->index();
                $table->string('pilot_name', 120)->nullable();
                $table->string('sector_mission', 160)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->unsignedInteger('people_current')->default(0);
                $table->unsignedInteger('people_peak')->default(0);
                $table->decimal('people_avg', 8, 1)->default(0);
                $table->unsignedInteger('vehicles_current')->default(0);
                $table->unsignedInteger('vehicles_peak')->default(0);
                $table->unsignedInteger('hotspots_peak')->default(0);
                $table->unsignedInteger('crowd_alerts_count')->default(0);
                $table->string('ai_mode', 30)->default('object');
                $table->unsignedInteger('monitoring_duration_seconds')->default(0);
                $table->text('summary_narrative');
                $table->text('recommendations')->nullable();
                $table->json('snapshot_paths')->nullable();
                $table->timestamp('observed_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: preserve official mission reports.
    }
};
