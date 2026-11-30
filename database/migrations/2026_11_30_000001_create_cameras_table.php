<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cameras')) {
            Schema::create('cameras', function (Blueprint $table) {
                $table->id();
                $table->string('camera_code', 30)->unique();
                $table->string('fingerprint', 64)->unique();
                $table->string('name', 150);
                $table->string('normalized_name', 180)->index();
                $table->enum('category', ['Publik', 'Kantor'])->default('Publik')->index();
                $table->string('region', 100)->nullable()->index();
                $table->string('source_portal', 100)->index();
                $table->string('stream_type', 40)->default('HLS');
                $table->text('stream_url');
                $table->json('backup_urls')->nullable();
                $table->boolean('use_proxy')->default(false);
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('location', 200);
                $table->enum('status', ['Online', 'Offline'])->default('Online')->index();
                $table->timestamp('last_checked_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: do not drop existing production data automatically.
    }
};
