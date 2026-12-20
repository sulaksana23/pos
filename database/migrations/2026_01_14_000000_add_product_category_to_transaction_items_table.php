<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->string('product_category', 64)->nullable()->after('product_name');
        });

        // Isi snapshot kategori untuk item transaksi lama dari data produk saat ini.
        DB::table('transaction_items')
            ->whereNull('product_category')
            ->update([
                'product_category' => DB::raw('(SELECT products.category FROM products WHERE products.id = transaction_items.product_id)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('product_category');
        });
    }
};
