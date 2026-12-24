<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk registration from a spreadsheet: checked first, saved only after review.
 * The parsed rows are kept encrypted until the import is done or discarded, then erased.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_imports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('office_id')->constrained('offices');
            $table->foreignId('user_id')->constrained('users');
            $table->string('filename', 150);
            $table->string('status', 20)->default('checked');   // checked | imported | discarded | expired
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('valid_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('duplicate_count')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->json('issues')->nullable();                 // row numbers, columns and messages: no values
            $table->longText('payload')->nullable();            // encrypted rows, erased after use
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_imports');
    }
};
