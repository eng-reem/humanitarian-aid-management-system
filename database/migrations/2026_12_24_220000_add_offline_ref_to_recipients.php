<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Receipts recorded offline carry the device's own id, so syncing twice never records twice. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('distribution_recipients', function (Blueprint $table) {
            $table->string('offline_ref', 40)->nullable()->unique()->after('receipt_channel');
        });
    }

    public function down(): void
    {
        Schema::table('distribution_recipients', fn (Blueprint $table) => $table->dropColumn('offline_ref'));
    }
};
