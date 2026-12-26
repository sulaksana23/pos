<?php

namespace Database\Seeders;

use App\Models\DiningTable;
use App\Models\TableReservation;
use App\Models\User;
use App\Support\StoreClock;
use Illuminate\Database\Seeder;

class DemoReservationSeeder extends Seeder
{
    /**
     * Buat contoh reservasi meja hari ini agar halaman Reservasi tidak kosong.
     */
    public function run(): void
    {
        if (TableReservation::exists()) {
            return;
        }

        $user = User::first();
        $tables = DiningTable::query()
            ->active()
            ->orderByRaw('LENGTH(number), number')
            ->get()
            ->keyBy('number');

        if (! $user || $tables->isEmpty()) {
            return;
        }

        $samples = [
            [
                'table' => '2',
                'customer_name' => 'Siti Rahma',
                'customer_phone' => '081234567801',
                'party_size' => 2,
                'time' => '12:00',
                'note' => 'Dekat jendela',
                'status' => TableReservation::STATUS_SEATED,
                'seated_at' => StoreClock::startOf(StoreClock::today())->addMinutes(725),
            ],
            [
                'table' => '5',
                'customer_name' => 'Budi Santoso',
                'customer_phone' => '081234567802',
                'party_size' => 4,
                'time' => '19:00',
                'note' => null,
                'status' => TableReservation::STATUS_BOOKED,
                'seated_at' => null,
            ],
            [
                'table' => '7',
                'customer_name' => 'Andi Wijaya',
                'customer_phone' => '081234567803',
                'party_size' => 6,
                'time' => '20:30',
                'note' => 'Ada perayaan ulang tahun',
                'status' => TableReservation::STATUS_BOOKED,
                'seated_at' => null,
            ],
        ];

        foreach ($samples as $sample) {
            $table = $tables->get($sample['table']);

            if (! $table) {
                continue;
            }

            TableReservation::create([
                'dining_table_id' => $table->id,
                'table_number' => $table->number,
                'customer_name' => $sample['customer_name'],
                'customer_phone' => $sample['customer_phone'],
                'party_size' => $sample['party_size'],
                'reserved_at' => StoreClock::today()->setTimeFromTimeString($sample['time']),
                'note' => $sample['note'],
                'status' => $sample['status'],
                'seated_at' => $sample['seated_at'],
                'user_id' => $user->id,
            ]);
        }
    }
}
