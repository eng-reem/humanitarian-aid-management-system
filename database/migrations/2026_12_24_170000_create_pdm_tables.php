<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Post-distribution monitoring (PDM): a random sample of households that received
 * assistance is called back and asked a short, coded questionnaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdm_surveys', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('distribution_id')->unique()->constrained('distributions');
            $table->unsignedSmallInteger('sample_size');
            $table->string('status', 20)->default('open');   // open | closed
            $table->date('due_date');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pdm_interviews', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('survey_id')->constrained('pdm_surveys')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('distribution_recipients');
            $table->foreignId('household_id')->constrained('households');
            $table->string('status', 20)->default('pending');  // pending | completed | unreachable | refused
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('method', 10)->nullable();          // phone | visit
            $table->json('answers')->nullable();               // coded answers only
            $table->text('comment')->nullable();               // encrypted free text
            $table->foreignId('feedback_case_id')->nullable()->constrained('feedback_cases');
            $table->foreignId('interviewer_id')->nullable()->constrained('users');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['survey_id', 'recipient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdm_interviews');
        Schema::dropIfExists('pdm_surveys');
    }
};
