<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warehouses and an append-only stock ledger. The balance of an item in a
 * warehouse is the sum of its movements; movements are never edited or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('modality', 20)->unique();       // the in-kind distribution type it serves
            $table->string('name_en');
            $table->string('name_ar');
            $table->string('unit', 20)->default('unit');
            $table->decimal('unit_weight_kg', 6, 2)->nullable();
            $table->unsignedInteger('low_stock_threshold')->default(100);
            $table->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 20)->unique();
            $table->foreignId('office_id')->constrained('offices');
            $table->string('name');
            $table->string('governorate', 40);
            $table->string('locality', 60)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('warehouse_id')->constrained('warehouses');
            $table->foreignId('item_id')->constrained('inventory_items');
            $table->string('type', 20)->index();             // receipt | dispatch | return | loss | adjustment
            $table->integer('quantity');                      // signed: + in, − out
            $table->foreignId('distribution_id')->nullable()->constrained('distributions');
            $table->string('reference', 60)->nullable();      // waybill / goods received note number
            $table->string('source', 120)->nullable();        // supplier or donor (fictional)
            $table->string('note', 500)->nullable();
            $table->timestamp('occurred_at');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['warehouse_id', 'item_id']);
        });

        Schema::table('distributions', function (Blueprint $table) {
            $table->foreignId('warehouse_id')->nullable()->after('location')->constrained('warehouses');
        });
    }

    public function down(): void
    {
        Schema::table('distributions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_id');
        });
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('inventory_items');
    }
};
