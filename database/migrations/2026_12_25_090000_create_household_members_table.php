<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Household members (BR-BEN-2, BR-BEN-8). A member who leaves is kept with the date and reason,
 * never deleted. When a household's member list is complete (members_recorded), its counts
 * (size, females, males, children under 5, elderly, disability) are computed from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_members', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('household_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_head')->default(false);
            $table->string('full_name', 100);
            $table->char('sex', 1);                              // f | m
            $table->unsignedSmallInteger('birth_year');
            $table->string('relationship', 20);                  // to the head; 'head' for the head
            $table->boolean('disability')->default(false);
            $table->boolean('chronic_illness')->default(false);
            $table->boolean('pregnant_or_lactating')->default(false);
            $table->date('left_at')->nullable();
            $table->string('left_reason', 20)->nullable();
            $table->timestamps();
            $table->index(['household_id', 'left_at']);
        });

        Schema::table('households', function (Blueprint $table) {
            $table->boolean('members_recorded')->default(false)->after('disabled_members');
        });

        // Existing households: the head becomes the first member; counts stay as typed until the list is completed.
        DB::table('households')->orderBy('id')->select('id', 'head_name', 'head_gender', 'head_birth_year', 'created_at')
            ->chunk(500, function ($rows) {
                DB::table('household_members')->insert($rows->map(fn ($h) => [
                    'ulid' => strtolower((string) Str::ulid()), 'household_id' => $h->id, 'is_head' => true,
                    'full_name' => $h->head_name, 'sex' => $h->head_gender, 'birth_year' => $h->head_birth_year,
                    'relationship' => 'head', 'created_at' => $h->created_at, 'updated_at' => $h->created_at,
                ])->all());
            });
    }

    public function down(): void
    {
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn('members_recorded'));
        Schema::dropIfExists('household_members');
    }
};
