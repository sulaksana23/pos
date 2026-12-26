<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedBigInteger('debt')->default(0)->comment('Sisa kasbon');
        });

        Schema::table('transaction_returns', function (Blueprint $table) {
            $table->unsignedBigInteger('debt_reduction')->default(0)->comment('Bagian retur yang memotong kasbon');
        });

        Schema::table('cash_closings', function (Blueprint $table) {
            $table->unsignedBigInteger('cash_debt_payments')->default(0);
        });

        Schema::create('debt_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('method', 16)->default('cash');
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('debt_after')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('debt_payments');
        Schema::table('cash_closings', fn (Blueprint $table) => $table->dropColumn('cash_debt_payments'));
        Schema::table('transaction_returns', fn (Blueprint $table) => $table->dropColumn('debt_reduction'));
        Schema::table('customers', fn (Blueprint $table) => $table->dropColumn('debt'));
    }
};
