<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Feedback & complaints mechanism (CFM): cases and their timeline. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback_cases', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('reference', 30)->unique();
            $table->foreignId('office_id')->constrained('offices');                    // receiving office (scope)
            $table->foreignId('project_id')->nullable()->constrained('projects');
            $table->foreignId('household_id')->nullable()->constrained('households');
            $table->string('channel', 30);
            $table->string('category', 40)->index();
            $table->string('sensitivity', 20)->index();                                 // normal | sensitive | restricted
            $table->string('priority', 20);                                             // low | normal | high | urgent
            $table->string('status', 20)->default('received')->index();
            $table->boolean('anonymous')->default(false);
            $table->text('complainant_name')->nullable();                               // encrypted
            $table->text('complainant_phone')->nullable();                              // encrypted
            $table->string('complainant_gender', 1)->nullable();
            $table->string('complainant_age_group', 20)->nullable();
            $table->string('governorate', 30)->nullable();                              // where the person lives now
            $table->text('description');                                                // encrypted
            $table->foreignId('concerned_user_id')->nullable()->constrained('users');   // staff member the case is about (CFM-R4)
            $table->foreignId('assigned_to')->nullable()->constrained('users');
            $table->string('referred_to', 150)->nullable();
            $table->timestamp('acknowledge_due_at')->nullable();
            $table->timestamp('resolve_due_at')->nullable()->index();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->text('resolution')->nullable();                                     // encrypted
            $table->boolean('complainant_informed')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });

        Schema::create('feedback_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('feedback_case_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('type', 20);           // status | assignment | note | referral
            $table->string('status', 20)->nullable();
            $table->text('body')->nullable();     // encrypted
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_updates');
        Schema::dropIfExists('feedback_cases');
    }
};
