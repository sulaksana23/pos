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
        Schema::table('transaction_items', function (Blueprint $table) {
            $table->unsignedInteger('discount')->default(0)->after('subtotal')->comment('Diskon nominal per baris item');
        });

        Schema::table('transaction_return_items', function (Blueprint $table) {
            $table->unsignedInteger('discount_share')->default(0)->after('subtotal')->comment('Porsi diskon item yang ikut diretur');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transaction_return_items', function (Blueprint $table) {
            $table->dropColumn('discount_share');
        });

        Schema::table('transaction_items', function (Blueprint $table) {
            $table->dropColumn('discount');
        });
    }
};
