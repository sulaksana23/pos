<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('name', 20);
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('price');
            $table->string('barcode', 64)->nullable()->unique();
            $table->timestamps();

            $table->unique(['product_id', 'name']);
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->unsignedInteger('unit_qty')->default(1)->comment('Isi per satuan yang terjual, dalam biji');
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('unit_qty');
        });

        Schema::dropIfExists('product_units');
    }
};
