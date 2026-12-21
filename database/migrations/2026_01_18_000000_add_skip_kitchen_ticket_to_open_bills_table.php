<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('open_bills', function (Blueprint $table) {
            // Pesanan hasil pisah bill tidak membuat tiket dapur baru:
            // tiket dapur tetap di pesanan asal agar dapur tidak memasak ulang.
            $table->boolean('skip_kitchen_ticket')->default(false)->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('open_bills', function (Blueprint $table) {
            $table->dropColumn('skip_kitchen_ticket');
        });
    }
};
