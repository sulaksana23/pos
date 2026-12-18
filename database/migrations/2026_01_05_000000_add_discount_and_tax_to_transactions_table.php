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
        Schema::table('transactions', function (Blueprint $table) {
            $table->unsignedInteger('subtotal')->default(0)->after('total');
            $table->unsignedInteger('discount')->default(0)->after('subtotal');
            $table->decimal('tax_rate', 5, 2)->default(0)->after('discount');
            $table->unsignedInteger('tax')->default(0)->after('tax_rate');
        });

        // Transaksi lama tidak punya diskon/pajak: subtotal sama dengan total.
        DB::table('transactions')->update(['subtotal' => DB::raw('total')]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['subtotal', 'discount', 'tax_rate', 'tax']);
        });
    }
};
