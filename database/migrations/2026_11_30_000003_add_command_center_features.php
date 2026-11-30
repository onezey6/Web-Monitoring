<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cameras') && ! Schema::hasColumn('cameras', 'is_pinned')) {
            Schema::table('cameras', function (Blueprint $table): void {
                $table->boolean('is_pinned')->default(false)->after('status')->index();
            });
        }

        if (! Schema::hasTable('camera_incidents')) {
            Schema::create('camera_incidents', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('camera_id')->constrained('cameras')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->enum('severity', ['info', 'warning', 'critical'])->default('info');
                $table->text('note');
                $table->timestamp('captured_at')->useCurrent();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: preserve existing camera & incident records.
    }
};
