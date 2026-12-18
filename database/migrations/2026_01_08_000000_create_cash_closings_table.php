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
        Schema::create('cash_closings', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('opening_cash')->default(0);
            $table->unsignedInteger('cash_sales')->default(0);
            $table->unsignedInteger('cash_refunds')->default(0);
            $table->integer('expected_cash')->default(0);
            $table->integer('counted_cash')->default(0);
            $table->integer('difference')->default(0)->comment('Kas dihitung - kas seharusnya');
            $table->string('note')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cash_closings');
    }
};
