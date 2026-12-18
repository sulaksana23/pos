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
        Schema::create('transaction_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('reason');
            $table->unsignedInteger('gross_amount')->default(0)->comment('Nilai barang sebelum diskon/pajak');
            $table->unsignedInteger('discount_share')->default(0);
            $table->unsignedInteger('tax_share')->default(0);
            $table->unsignedInteger('refund_total')->default(0)->comment('Uang yang dikembalikan ke pelanggan');
            $table->unsignedInteger('cost_total')->default(0)->comment('Modal barang yang diretur');
            $table->timestamps();
        });

        Schema::create('transaction_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transaction_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->unsignedInteger('price');
            $table->unsignedInteger('cost')->default(0);
            $table->unsignedSmallInteger('qty');
            $table->unsignedInteger('subtotal');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_return_items');
        Schema::dropIfExists('transaction_returns');
    }
};
