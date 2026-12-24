<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a project promised its donor, per indicator in config('aid.indicators'). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('indicator', 40);
            $table->decimal('target', 15, 2);
            $table->timestamps();
            $table->unique(['project_id', 'indicator']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_targets');
    }
};
