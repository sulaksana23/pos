<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kode yang dibuat pelanggan dari halaman QR meja untuk melunasi pesanannya sendiri.
        Schema::table('qris_charges', function (Blueprint $table) {
            $table->foreignId('open_bill_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qris_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('open_bill_id');
        });
    }
};
