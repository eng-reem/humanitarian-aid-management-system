<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Most of Gaza's population is displaced. Each household keeps its ORIGINAL residence
 * (governorate + district columns) and its CURRENT location, which drives operations:
 * the serving field office, distribution targeting and the dashboard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->string('displacement_status', 20)->default('resident')->after('address')->index(); // resident | displaced
            $table->string('current_governorate', 30)->nullable()->after('displacement_status')->index();
            $table->string('current_locality', 40)->nullable()->after('current_governorate');
            $table->string('shelter_type', 30)->nullable()->after('current_locality');
            $table->string('shelter_name', 150)->nullable()->after('shelter_type');
            $table->date('displaced_since')->nullable()->after('shelter_name');
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropIndex(['displacement_status']);
            $table->dropIndex(['current_governorate']);
            $table->dropColumn(['displacement_status', 'current_governorate', 'current_locality', 'shelter_type', 'shelter_name', 'displaced_since']);
        });
    }
};
