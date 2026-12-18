<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('active')->default(true)->after('role');
        });

        Schema::table('transactions', function (Blueprint $table) {
            $table->string('payment_method', 16)->default('cash')->after('change');
            $table->string('status', 16)->default('completed')->after('payment_method');
            $table->timestamp('voided_at')->nullable()->after('status');
            $table->string('void_reason')->nullable()->after('voided_at');
            $table->foreignId('voided_by')->nullable()->after('void_reason')->constrained('users')->nullOnDelete();

            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transactions', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('voided_by');
            $table->dropColumn(['payment_method', 'status', 'voided_at', 'void_reason']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('active');
        });
    }
};
