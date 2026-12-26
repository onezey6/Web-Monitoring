<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('login_audit_logs')) {
            Schema::create('login_audit_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('identifier', 150)->nullable();
                $table->string('role', 30)->nullable();
                $table->string('status', 20)->index();
                $table->string('ip_address', 64)->nullable()->index();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: preserve security audit trail.
    }
};
