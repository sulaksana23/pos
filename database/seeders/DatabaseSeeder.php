<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@pos.test'],
            [
                'name' => 'Admin Toko',
                'password' => 'password',
                'role' => User::ROLE_SUPERADMIN,
                'active' => true,
            ],
        );

        $this->call([
            ProductSeeder::class,
            DemoTableSeeder::class,
            DemoTransactionSeeder::class,
            DemoExpenseSeeder::class,
            DemoOpenBillSeeder::class,
            DemoReservationSeeder::class,
            DemoStoreSeeder::class,
        ]);
    }
}
