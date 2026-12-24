<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When and why a household's personal data was erased (consent withdrawn, or retention period over). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->timestamp('anonymised_at')->nullable()->after('status');
            $table->string('anonymised_reason', 30)->nullable()->after('anonymised_at');
        });
        Schema::table('feedback_cases', function (Blueprint $table) {
            $table->timestamp('contact_erased_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn(['anonymised_at', 'anonymised_reason']));
        Schema::table('feedback_cases', fn (Blueprint $table) => $table->dropColumn('contact_erased_at'));
    }
};
