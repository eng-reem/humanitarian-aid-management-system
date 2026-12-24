<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Donors, grants, allocations of grants to projects, and the reports owed to donors
 * (FR-PRG-1..3, BR-PRG-1/2). A project's donors now come from its allocations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('donors', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name', 150)->unique();
            $table->string('type', 20);                 // government, multilateral, foundation, private, other
            $table->string('country', 80)->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('grants', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('donor_id')->constrained();
            $table->foreignId('office_id')->constrained();   // managing office
            $table->string('donor_reference', 60);
            $table->string('title', 200);
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            // Shekels per unit of the grant currency, as in the agreement's budget (1 for ILS):
            // used only to compare funding with project budgets, which are in shekels.
            $table->decimal('exchange_rate', 12, 6)->default(1);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('pipeline')->index();   // pipeline, active, closed
            $table->text('conditions')->nullable();
            $table->timestamps();
            $table->unique(['donor_id', 'donor_reference']);
        });

        Schema::create('grant_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained();
            $table->decimal('amount', 14, 2);               // in the grant's currency
            $table->timestamps();
            $table->unique(['grant_id', 'project_id']);
        });

        Schema::create('grant_reports', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('grant_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);                     // narrative, financial, combined
            $table->string('title', 150);
            $table->date('due_date')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        // Donors already typed on projects become donor records (nothing is lost; the column stays, optional).
        $names = DB::table('projects')->whereNotNull('donor_name')->distinct()->pluck('donor_name');
        foreach ($names as $name) {
            DB::table('donors')->insert(['ulid' => strtolower((string) Str::ulid()), 'name' => $name, 'type' => 'other', 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::table('projects', fn (Blueprint $table) => $table->string('donor_name', 150)->nullable()->change());
    }

    public function down(): void
    {
        Schema::dropIfExists('grant_reports');
        Schema::dropIfExists('grant_allocations');
        Schema::dropIfExists('grants');
        Schema::dropIfExists('donors');
    }
};
