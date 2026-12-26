<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\User;
use App\Support\StoreClock;
use Illuminate\Database\Seeder;

class DemoExpenseSeeder extends Seeder
{
    /**
     * Buat contoh beban operasional beberapa hari terakhir agar laporan
     * laba bersih & arus kas langsung terisi.
     */
    public function run(): void
    {
        if (Expense::exists()) {
            return;
        }

        $user = User::firstOrFail();

        $samples = [
            [6, 'listrik', 'Token listrik', 200000, 'qris'],
            [5, 'bahan', 'Belanja bahan baku', 350000, 'transfer'],
            [3, 'transport', 'Ongkos kirim supplier', 75000, 'cash'],
            [1, 'perlengkapan', 'Gelas & sedotan', 120000, 'cash'],
            [0, 'lainnya', 'Kebersihan toko', 50000, 'cash'],
        ];

        foreach ($samples as [$daysAgo, $category, $description, $amount, $method]) {
            $date = StoreClock::today()->subDays($daysAgo);

            Expense::create([
                'date' => $date->toDateString(),
                'category' => $category,
                'description' => $description,
                'amount' => $amount,
                'payment_method' => $method,
                'note' => null,
                'user_id' => $user->id,
            ]);
        }

        $this->command?->info('Beban operasional demo dibuat: '.Expense::count().' catatan.');
    }
}
