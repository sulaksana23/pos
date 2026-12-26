<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cashier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->bigInteger('opening_cash')->default(0);
            $table->bigInteger('cash_sales')->default(0);
            $table->bigInteger('cash_debt_payments')->default(0);
            $table->bigInteger('cash_refunds')->default(0);
            $table->bigInteger('cash_expenses')->default(0);
            $table->bigInteger('cash_in')->default(0);
            $table->bigInteger('cash_out')->default(0);
            $table->bigInteger('expected_cash')->default(0);
            $table->bigInteger('counted_cash')->default(0);
            $table->bigInteger('difference')->default(0);
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'closed_at']);
        });

        Schema::create('cashier_shift_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_shift_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('direction', 8)->comment('in / out');
            $table->unsignedBigInteger('amount');
            $table->string('note');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cashier_shift_movements');
        Schema::dropIfExists('cashier_shifts');
    }
};
