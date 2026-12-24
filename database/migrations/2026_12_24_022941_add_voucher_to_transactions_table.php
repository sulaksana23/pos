<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->foreignId('voucher_id')->nullable()->after('points_discount')->constrained()->nullOnDelete();
            $table->string('voucher_code', 32)->nullable()->after('voucher_id');
            $table->unsignedInteger('voucher_discount')->default(0)->after('voucher_code')->comment('Sudah termasuk di kolom discount');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('voucher_id');
            $table->dropColumn(['voucher_code', 'voucher_discount']);
        });
    }
};
