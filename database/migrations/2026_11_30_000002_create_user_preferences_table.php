<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_preferences')) {
            Schema::create('user_preferences', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->enum('active_theme', ['dark', 'light'])->default('dark');
                $table->enum('default_grid', ['1x1', '2x2', '3x3'])->default('2x2');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: do not drop user preferences automatically.
    }
};
