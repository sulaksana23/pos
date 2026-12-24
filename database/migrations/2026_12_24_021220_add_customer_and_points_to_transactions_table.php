<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->unsignedInteger('points_earned')->default(0)->after('customer_id');
            $table->unsignedInteger('points_redeemed')->default(0)->after('points_earned');
            $table->unsignedInteger('points_discount')->default(0)->after('points_redeemed')->comment('Potongan Rp dari tukar poin (sudah termasuk di kolom discount)');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropColumn(['points_earned', 'points_redeemed', 'points_discount']);
        });
    }
};
