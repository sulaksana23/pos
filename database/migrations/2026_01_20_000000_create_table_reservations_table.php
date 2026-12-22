<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_table_id')->nullable()->constrained('dining_tables')->nullOnDelete();
            $table->string('table_number', 20);
            $table->string('customer_name', 100);
            $table->string('customer_phone', 30)->nullable();
            $table->unsignedSmallInteger('party_size')->default(1);
            $table->dateTime('reserved_at');
            $table->string('note', 255)->nullable();
            $table->string('status', 20)->default('booked');
            $table->timestamp('seated_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['reserved_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_reservations');
    }
};
