<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Bahan baku dibeli dan distok seperti produk lain, tetapi tidak dijual di kasir.
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_ingredient')->default(false);
            $table->string('unit_name', 20)->nullable();
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('products')->restrictOnDelete();
            $table->bigInteger('qty');
            $table->timestamps();

            $table->unique(['product_id', 'ingredient_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recipe_items');
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn(['is_ingredient', 'unit_name']));
    }
};
