<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Which half of the Trial Test a new customer is in
            // (App\Enums\TrialGroup). Null for everyone who was never in it.
            $table->string('trial_group', 32)->nullable()->after('free_access_kind');
        });
    }

    /**
     * Rolling back forgets who was in which half, which ends the test: the
     * results so far can't be read any more.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('trial_group');
        });
    }
};
