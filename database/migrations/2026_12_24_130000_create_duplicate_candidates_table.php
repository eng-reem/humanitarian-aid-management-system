<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Possible duplicate households found by the data-quality check, and the reviewer's decision. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duplicate_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_a_id')->constrained('households');
            $table->foreignId('household_b_id')->constrained('households');
            $table->json('reasons');                                  // phone | national_id | name
            $table->unsignedTinyInteger('score');
            $table->string('status', 20)->default('pending')->index(); // pending | not_duplicate | confirmed
            $table->foreignId('kept_household_id')->nullable()->constrained('households');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['household_a_id', 'household_b_id']);
        });

        Schema::table('households', function (Blueprint $table) {
            $table->foreignId('duplicate_of_id')->nullable()->after('status')->constrained('households');
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table) {
            $table->dropConstrainedForeignId('duplicate_of_id');
        });
        Schema::dropIfExists('duplicate_candidates');
    }
};
