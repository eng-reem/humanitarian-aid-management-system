<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inter-agency coordination: partners exchange lists of ID numbers hashed with a key agreed
 * between them (AID_COORDINATION_KEY), never names or plain ID numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->char('coordination_hash', 64)->nullable()->index()->after('national_id_index');
        });
        Schema::create('partner_imports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('partner_name', 150);
            $table->unsignedInteger('rows');
            $table->unsignedInteger('matched');
            $table->unsignedInteger('rejected')->default(0);
            $table->foreignId('imported_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('partner_assistance', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('partner_imports')->cascadeOnDelete();
            $table->char('coordination_hash', 64)->index();
            $table->string('assistance_type', 20); // food | hygiene | cash | other
            $table->date('assisted_on')->index();
            $table->foreignId('household_id')->nullable()->constrained('households')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_assistance');
        Schema::dropIfExists('partner_imports');
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn('coordination_hash'));
    }
};
