<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satuan yang masih ada di pesanan terbuka tidak boleh dihapus: harganya dipakai saat dibayar.
        Schema::table('open_bill_items', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->constrained('product_units');
            $table->unsignedInteger('unit_qty')->default(1);
        });

        // Uang kembali dari supplier disimpan sebagai pembayaran negatif.
        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->bigInteger('amount')->change();
        });
    }

    public function down(): void
    {
        Schema::table('open_bill_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropColumn('unit_qty');
        });
    }
};
