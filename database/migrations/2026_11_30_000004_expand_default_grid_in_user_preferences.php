<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('user_preferences') && Schema::hasColumn('user_preferences', 'default_grid')) {
            Schema::table('user_preferences', function (Blueprint $table) {
                $table->string('default_grid', 10)->default('2x2')->change();
            });
        }
    }

    public function down(): void
    {
        // Non-destructive policy: retain expanded grid preference values.
    }
};
