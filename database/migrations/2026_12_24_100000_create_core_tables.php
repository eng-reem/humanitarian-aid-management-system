<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ORG — office tree: HQ → country offices → field offices.
        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('offices');
            $table->string('code', 20)->unique();
            $table->string('type', 20); // hq | country | field
            $table->string('name_en');
            $table->string('name_ar');
            $table->char('country_code', 2)->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('office_id')->nullable()->after('id')->constrained('offices');
            $table->string('locale', 2)->default('en')->after('email');
            $table->boolean('is_active')->default(true)->after('locale');
        });

        // PRG — projects.
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 30)->unique();
            $table->string('name');
            $table->foreignId('office_id')->constrained('offices');
            $table->string('sector', 30);
            $table->string('donor_name');
            $table->string('status', 20)->default('pipeline')->index();
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('budget', 15, 2)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        // BEN — households. Phone and national ID are encrypted (AID_DATA_KEY)
        // and searchable only through an HMAC blind index (AID_BLIND_INDEX_KEY).
        Schema::create('households', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('reference', 30)->unique();
            $table->foreignId('office_id')->constrained('offices');
            $table->string('head_name');
            $table->string('head_gender', 1); // f | m
            $table->unsignedSmallInteger('head_birth_year');
            $table->text('phone')->nullable();
            $table->char('phone_index', 64)->nullable()->index();
            $table->text('national_id')->nullable();
            $table->char('national_id_index', 64)->nullable()->index();
            $table->string('governorate');
            $table->string('district');
            $table->string('address')->nullable();
            $table->unsignedTinyInteger('size');
            $table->unsignedTinyInteger('females')->default(0);
            $table->unsignedTinyInteger('males')->default(0);
            $table->unsignedTinyInteger('children_under_5')->default(0);
            $table->unsignedTinyInteger('elderly')->default(0);
            $table->unsignedTinyInteger('disabled_members')->default(0);
            $table->unsignedTinyInteger('vulnerability_score')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('consent_given_at');
            $table->foreignId('registered_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        // BEN — enrolment of a household in a project (two-step eligibility).
        Schema::create('enrolments', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('project_id')->constrained();
            $table->foreignId('household_id')->constrained();
            $table->string('status', 30)->default('pending_verification')->index();
            $table->foreignId('verified_by')->nullable()->constrained('users');
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->unique(['project_id', 'household_id']);
        });

        // DLV — distributions: food parcels, hygiene kits or cash by redemption code.
        Schema::create('distributions', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 30)->unique();
            $table->foreignId('project_id')->constrained();
            $table->string('title');
            $table->string('modality', 20); // food_parcel | hygiene_kit | cash
            $table->string('status', 20)->default('draft')->index();
            $table->date('planned_date');
            $table->string('location');
            $table->unsignedSmallInteger('items_per_household')->nullable();
            $table->decimal('cash_amount', 12, 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->date('codes_expire_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('distribution_recipients', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('distribution_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_id')->constrained();
            $table->string('status', 20)->default('listed')->index(); // listed | received | absent
            $table->unsignedSmallInteger('quantity')->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->text('redemption_code');                 // encrypted, shown on the voucher
            $table->char('redemption_code_index', 64)->unique(); // blind index used to redeem
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->string('receipt_channel', 10)->nullable(); // web | api | code
            $table->string('proxy_name')->nullable();
            $table->timestamps();
            // DLV-R2: one receipt per household per distribution.
            $table->unique(['distribution_id', 'household_id']);
        });

        // CORE — audit trail (who did what, through which channel).
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('action', 60)->index();
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('channel', 10)->default('web');
            $table->json('properties')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('distribution_recipients');
        Schema::dropIfExists('distributions');
        Schema::dropIfExists('enrolments');
        Schema::dropIfExists('households');
        Schema::dropIfExists('projects');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('office_id');
            $table->dropColumn(['locale', 'is_active']);
        });
        Schema::dropIfExists('offices');
    }
};
