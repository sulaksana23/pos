<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Snapshot pilihan varian/modifier per baris item.
     */
    public function up(): void
    {
        foreach (['transaction_items', 'open_bill_items', 'kitchen_ticket_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->json('modifiers')->nullable()->after('note');
            });
        }
    }

    public function down(): void
    {
        foreach (['transaction_items', 'open_bill_items', 'kitchen_ticket_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('modifiers');
            });
        }
    }
};
