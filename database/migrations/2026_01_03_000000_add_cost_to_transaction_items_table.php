<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->unsignedInteger('cost')->default(0)->after('price')->comment('Harga beli saat transaksi (snapshot)');
        });

        // Isi snapshot modal transaksi lama dari harga beli produk saat ini.
        DB::table('products')->select(['id', 'cost'])->orderBy('id')->chunk(200, function ($products) {
            foreach ($products as $product) {
                DB::table('transaction_items')
                    ->where('product_id', $product->id)
                    ->where('cost', 0)
                    ->update(['cost' => $product->cost]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('cost');
        });
    }
};
