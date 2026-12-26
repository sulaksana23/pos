<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel yang barisnya milik satu cabang. Data lama menjadi milik cabang pertama.
     */
    private const OWNED = [
        'transactions', 'transaction_returns', 'open_bills', 'kitchen_tickets', 'dining_tables', 'table_reservations',
        'stock_adjustments', 'product_batches', 'purchases', 'purchase_payments', 'expenses', 'debt_payments',
        'cash_closings', 'cashier_shifts', 'users',
    ];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('printer_host')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        DB::table('branches')->insert(['name' => 'Pusat', 'created_at' => now(), 'updated_at' => now()]);

        foreach (self::OWNED as $owned) {
            Schema::table($owned, function (Blueprint $table) {
                $table->foreignId('branch_id')->default(1)->index()->constrained();
            });
        }

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique(['number']);
            $table->unique(['branch_id', 'number']);
        });

        Schema::table('cash_closings', function (Blueprint $table) {
            $table->dropUnique(['date']);
            $table->unique(['branch_id', 'date']);
        });

        Schema::create('branch_stocks', function (Blueprint $table) {
            $table->comment('Stok di luar cabang pertama; sisa products.stock ada di cabang pertama');
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('qty')->default(0);
            $table->timestamps();

            $table->unique(['branch_id', 'product_id']);
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_branch_id')->index()->constrained('branches');
            $table->foreignId('to_branch_id')->index()->constrained('branches');
            $table->foreignId('user_id')->constrained();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name');
            $table->unsignedBigInteger('qty');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('branch_stocks');

        Schema::table('cash_closings', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'date']);
            $table->unique('date');
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique(['branch_id', 'number']);
            $table->unique('number');
        });

        foreach (self::OWNED as $owned) {
            Schema::table($owned, function (Blueprint $table) {
                $table->dropForeign(['branch_id']);
                $table->dropIndex(['branch_id']);
                $table->dropColumn('branch_id');
            });
        }

        Schema::dropIfExists('branches');
    }
};
