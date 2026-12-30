<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->bigInteger('adjustment')->default(0);
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->bigInteger('credit_limit')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('transactions', fn (Blueprint $table) => $table->dropColumn('adjustment'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('credit_limit'));
    }
};
