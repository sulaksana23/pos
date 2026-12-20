<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_bills', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('order_type', 20)->default('dine_in');
            $table->string('table_number', 20)->nullable();
            $table->string('customer_name', 100)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->constrained();
            $table->timestamps();
        });

        Schema::create('open_bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('open_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->string('product_category', 64)->nullable();
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('qty');
            $table->unsignedInteger('discount')->default(0);
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_bill_items');
        Schema::dropIfExists('open_bills');
    }
};
