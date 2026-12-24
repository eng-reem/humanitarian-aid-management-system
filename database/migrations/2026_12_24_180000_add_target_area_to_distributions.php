<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The area a distribution point serves: lists only include households living there now. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distributions', function (Blueprint $table) {
            $table->string('target_governorate', 40)->nullable()->after('location');
            $table->json('target_localities')->nullable()->after('target_governorate');
        });
    }

    public function down(): void
    {
        Schema::table('distributions', function (Blueprint $table) {
            $table->dropColumn(['target_governorate', 'target_localities']);
        });
    }
};
