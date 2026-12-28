<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaction_returns', function (Blueprint $table) {
            // Poin dari belanja yang ditarik, dan poin tukar yang dikembalikan, oleh retur ini.
            $table->unsignedBigInteger('points_deducted')->default(0);
            $table->unsignedBigInteger('points_restored')->default(0);
        });

        Schema::table('open_bills', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('open_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::table('transaction_returns', function (Blueprint $table) {
            $table->dropColumn(['points_deducted', 'points_restored']);
        });
    }
};
