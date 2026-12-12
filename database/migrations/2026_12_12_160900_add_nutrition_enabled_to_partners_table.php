<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            // Per-partner switch for Nutrition in the app, replacing the
            // NUTRITION_OPEN_TO / NUTRITION_TESTERS settings: off by default,
            // so nobody sees Nutrition until an admin ticks a partner (issue #163).
            $table->boolean('nutrition_enabled')->default(false)->after('geo_prompt_enabled');
        });
    }

    /**
     * Rolling back forgets which partners had Nutrition on: their members
     * stop seeing it until the switches are set again.
     */
    public function down(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('nutrition_enabled');
        });
    }
};
