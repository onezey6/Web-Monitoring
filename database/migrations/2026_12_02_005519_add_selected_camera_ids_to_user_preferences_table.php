<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('user_preferences', 'selected_camera_ids')) {
            Schema::table('user_preferences', function (Blueprint $table): void {
                $table->json('selected_camera_ids')->nullable()->after('custom_presets');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_preferences', 'selected_camera_ids')) {
            Schema::table('user_preferences', function (Blueprint $table): void {
                $table->dropColumn('selected_camera_ids');
            });
        }
    }
};
