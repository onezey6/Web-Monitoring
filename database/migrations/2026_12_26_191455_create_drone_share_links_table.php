<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drone_share_links')) {
            Schema::create('drone_share_links', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('drone_id')->constrained('drones')->cascadeOnDelete();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('token', 64)->unique();
                $table->string('label', 120)->nullable();
                $table->timestamp('expires_at')->index();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedInteger('views_count')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: preserve share audit trail.
    }
};
