<?php

namespace Database\Seeders;

use App\Models\DiningTable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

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
                'capacity' => $capacities[$index],
                'is_active' => true,
                // DatabaseSeeder memakai WithoutModelEvents, jadi token QR dan UUID diisi langsung.
                'public_token' => Str::random(32),
                'uuid' => (string) Str::uuid(),
            ]);
        }

        $this->command?->info('Meja demo dibuat: '.DiningTable::count().' meja.');
    }
}
