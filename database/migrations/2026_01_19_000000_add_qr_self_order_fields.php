<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->string('public_token', 40)->nullable()->unique()->after('number');
        });

        Schema::table('open_bills', function (Blueprint $table) {
            // 'kasir' = dibuat petugas, 'qr' = pesanan sendiri pelanggan via QR meja.
            $table->string('source', 20)->default('kasir')->after('note');
        });

        // Pesanan dari QR tidak punya petugas (pelanggan memesan sendiri).
        Schema::table('open_bills', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable()->change();
        });

        DB::table('dining_tables')
            ->whereNull('public_token')
            ->orderBy('id')
            ->get(['id'])
            ->each(function (object $table): void {
                DB::table('dining_tables')
                    ->where('id', $table->id)
                    ->update(['public_token' => Str::random(32)]);
            });
    }

    public function down(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropUnique(['public_token']);
            $table->dropColumn('public_token');
        });

        Schema::table('open_bills', function (Blueprint $table) {
            $table->dropColumn('source');
        });

        Schema::table('open_bills', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });

        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->nullable(false)->change();
        });
    }
};
