<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drones')) {
            Schema::create('drones', function (Blueprint $table): void {
                $table->id();
                $table->string('drone_code', 30)->unique();
                $table->string('name', 150);
                $table->string('drone_model', 120)->default('DJI Mavic 2 Enterprise');
                $table->string('pilot_name', 120)->nullable();
                $table->string('sector_mission', 150)->nullable();
                $table->string('stream_mode', 30)->default('RTMP_INGEST')->index();
                $table->string('stream_key', 80)->unique();
                $table->text('custom_stream_url')->nullable();
                $table->boolean('use_proxy')->default(true);
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('status', 20)->default('Standby')->index();
                $table->text('notes')->nullable();
                $table->timestamp('last_live_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: do not drop existing operational data automatically.
    }
};
