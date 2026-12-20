<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->string('order_type', 20)->default('dine_in')->after('payment_method');
            $table->string('table_number', 20)->nullable()->after('order_type');
            $table->string('customer_name', 100)->nullable()->after('table_number');
            $table->string('order_note', 255)->nullable()->after('customer_name');
        });
    }

    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropColumn(['order_type', 'table_number', 'customer_name', 'order_note']);
        });
    }
};
