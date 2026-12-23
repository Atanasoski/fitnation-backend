<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The one answer to "Where did you hear about us?" in onboarding
            // (App\Enums\HeardFrom). Null for everyone who was never asked.
            $table->string('heard_from', 32)->nullable()->after('onboarding_completed_at');
        });
    }

    /**
     * Rolling back forgets every answer: they are asked for only once.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('heard_from');
        });
    }
};
