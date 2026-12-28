<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->date('not_after')->nullable()->comment('Hari terakhir barang boleh datang');
            $table->unsignedBigInteger('returned_total')->default(0);
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->unsignedInteger('received_qty')->default(0);
            $table->unsignedInteger('returned_qty')->default(0);
        });

        DB::table('purchase_items')
            ->whereIn('purchase_id', DB::table('purchases')->where('status', 'received')->select('id'))
            ->update(['received_qty' => DB::raw('qty')]);

        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->default(1)->constrained();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->foreignId('user_id')->constrained();
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->unsignedInteger('qty');
            $table->date('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->default(1)->constrained();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->foreignId('user_id')->constrained();
            $table->string('reason', 20);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('total')->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_item_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->string('product_name');
            $table->unsignedInteger('qty');
            $table->unsignedInteger('cost');
            $table->unsignedBigInteger('subtotal');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_items');
        Schema::dropIfExists('purchase_returns');
        Schema::dropIfExists('purchase_receipt_items');
        Schema::dropIfExists('purchase_receipts');

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropColumn(['received_qty', 'returned_qty']);
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn(['not_after', 'returned_total']);
        });
    }
};
