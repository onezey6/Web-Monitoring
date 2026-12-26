<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drone_logs')) {
            Schema::create('drone_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('drone_id')->constrained('drones')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('log_type', 30)->default('flight_session')->index();
                $table->string('severity', 20)->default('info');
                $table->string('pilot_name', 120)->nullable();
                $table->string('sector_mission', 150)->nullable();
                $table->text('note')->nullable();
                $table->timestamp('started_at')->nullable()->index();
                $table->timestamp('ended_at')->nullable();
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: preserve operational history.
    }
};
