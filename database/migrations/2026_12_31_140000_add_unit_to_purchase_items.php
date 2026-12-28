<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Jumlah tetap per biji; nama dan isi mengingat satuan yang dipakai saat memesan.
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->constrained('product_units')->nullOnDelete();
            $table->string('unit_name', 20)->nullable();
            $table->unsignedInteger('unit_qty')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn(['unit_name', 'unit_qty']);
        });
    }
};
