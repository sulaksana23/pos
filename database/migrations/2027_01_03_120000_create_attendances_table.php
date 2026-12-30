<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('clock_in_at');
            $table->timestamp('clock_out_at')->nullable();
            $table->timestamps();

            $table->index(['branch_id', 'clock_in_at']);
        });

        // Satu orang hanya punya satu absensi yang masih berjalan.
        if (in_array(DB::connection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX attendances_one_open ON attendances (user_id) WHERE clock_out_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
