<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('kind', 16);
            $table->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('category', 64)->nullable();
            $table->unsignedInteger('buy_qty')->default(0);
            $table->unsignedInteger('free_qty')->default(0);
            $table->unsignedInteger('percent')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->string('start_time', 5)->nullable();
            $table->string('end_time', 5)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->string('promotion', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('promotion');
        });

        Schema::dropIfExists('promotions');
    }
};
