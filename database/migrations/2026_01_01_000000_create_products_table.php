<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 32)->unique();
            $table->string('name');
            $table->string('category', 64)->nullable();
            $table->unsignedInteger('price')->default(0)->comment('Harga jual dalam rupiah');
            $table->unsignedInteger('cost')->default(0)->comment('Harga beli dalam rupiah');
            $table->unsignedInteger('stock')->default(0);
            $table->unsignedSmallInteger('stock_alert')->default(5)->comment('Batas stok menipis');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
