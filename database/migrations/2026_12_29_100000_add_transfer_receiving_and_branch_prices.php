<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kiriman sebelum versi ini langsung memindahkan stok, jadi dianggap sudah diterima.
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->string('status', 16)->default('received');
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->timestamp('received_at')->nullable();
            $table->index(['to_branch_id', 'status']);
        });

        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->unsignedBigInteger('qty_received')->nullable();
        });

        DB::table('stock_transfer_items')->update(['qty_received' => DB::raw('qty')]);

        Schema::create('stock_transfer_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_item_id')->index()->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->date('expires_at');
            $table->unsignedBigInteger('qty');
            $table->timestamps();
        });

        Schema::create('branch_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->timestamps();
            $table->unique(['branch_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_prices');
        Schema::dropIfExists('stock_transfer_batches');

        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn('qty_received');
        });

        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropIndex(['to_branch_id', 'status']);
            $table->dropForeign(['received_by']);
            $table->dropColumn(['status', 'received_by', 'received_at']);
        });
    }
};
