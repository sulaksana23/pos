<?php

namespace Database\Seeders;

use App\Models\DiningTable;
use Illuminate\Database\Seeder;

class DemoTableSeeder extends Seeder
{
    /**
     * Buat 10 meja contoh agar kasir langsung punya pilihan meja.
     */
    public function run(): void
    {
        if (DiningTable::exists()) {
            return;
        }

        $capacities = [2, 2, 4, 4, 4, 4, 6, 6, 8, 8];

        foreach (range(1, 10) as $index => $number) {
            DiningTable::create([
                'number' => (string) $number,
                'capacity' => $capacities[$index] ?? 4,
                'is_active' => true,
            ]);
        }

        $this->command?->info('Meja demo dibuat: '.DiningTable::count().' meja.');
    }
}
