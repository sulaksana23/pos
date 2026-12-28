<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->string('business_type', 16)->default('restaurant');
        });

        // Admin pertama adalah pemilik toko dan tetap bisa membuka semua cabang.
        $owner = DB::table('users')->where('role', 'admin')->min('id');

        if ($owner !== null) {
            DB::table('users')->where('id', $owner)->update(['role' => 'superadmin']);
        }
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'superadmin')->update(['role' => 'admin']);

        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('business_type');
        });
    }
};
