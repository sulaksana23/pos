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
        Schema::create('transaction_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained()->cascadeOnDelete();
            $table->string('method', 16);
            $table->unsignedInteger('amount');
            $table->timestamps();

            $table->index(['method']);
        });

        // Isi pembayaran lama dari kolom payment_method & cash pada transaksi.
        $now = now();

        DB::table('transactions')->select(['id', 'payment_method', 'cash', 'total'])->orderBy('id')->chunk(500, function ($transactions) use ($now) {
            $rows = [];

            foreach ($transactions as $transaction) {
                $method = $transaction->payment_method ?: 'cash';
                $amount = max((int) $transaction->total, (int) $transaction->cash);

                $rows[] = [
                    'transaction_id' => $transaction->id,
                    'method' => in_array($method, ['cash', 'qris', 'transfer', 'card'], true) ? $method : 'cash',
                    'amount' => $amount,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($rows !== []) {
                DB::table('transaction_payments')->insert($rows);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_payments');
    }
};
