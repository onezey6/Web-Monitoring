<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_preferences') && ! Schema::hasColumn('user_preferences', 'custom_presets')) {
            Schema::table('user_preferences', function (Blueprint $table): void {
                $table->json('custom_presets')->nullable()->after('default_grid');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('user_preferences') && Schema::hasColumn('user_preferences', 'custom_presets')) {
            Schema::table('user_preferences', function (Blueprint $table): void {
                $table->dropColumn('custom_presets');
            });
        }
    }
};
