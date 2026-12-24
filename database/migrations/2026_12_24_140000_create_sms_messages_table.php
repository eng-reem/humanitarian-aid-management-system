<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Text messages to beneficiaries: distribution notices and redemption codes. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_messages', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('household_id')->nullable()->constrained('households');
            $table->foreignId('distribution_id')->nullable()->constrained('distributions');
            $table->foreignId('recipient_id')->nullable()->constrained('distribution_recipients');
            $table->string('template', 40)->index();
            $table->text('phone');                      // encrypted
            $table->text('body');                       // encrypted (may contain a redemption code)
            $table->string('status', 20)->default('queued')->index(); // queued | sent | failed
            $table->string('provider_id', 100)->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->index(['distribution_id', 'template']);
        });

        Schema::table('households', function (Blueprint $table) {
            $table->boolean('sms_opt_out')->default(false)->after('phone_index');
        });
    }

    public function down(): void
    {
        Schema::table('households', fn (Blueprint $table) => $table->dropColumn('sms_opt_out'));
        Schema::dropIfExists('sms_messages');
    }
};
