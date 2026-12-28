<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Promotion;
use App\Models\Supplier;
use Illuminate\Database\Seeder;

/**
 * Cabang toko, supplier langganan dengan lama temponya, dan dua promo contoh.
 */
class DemoStoreSeeder extends Seeder
{
    public function run(): void
    {
        Branch::firstOrCreate(['business_type' => Branch::RETAIL], ['name' => 'Toko Retail']);

        $suppliers = [
            ['CV Kopi Nusantara', '0812-3456-7801', 'Jl. Gatot Subroto 12, Denpasar', 'Biji kopi & susu', 30],
            ['UD Sumber Pangan', '0813-2211-4502', 'Pasar Badung Blok B3', 'Roti, tepung, gula', 14],
            ['PT Segar Minum', '0361-778899', 'Jl. By Pass Ngurah Rai 88', 'Air mineral & sirup', 7],
            ['Toko Camilan Bu Made', '0857-3900-1203', 'Jl. Hayam Wuruk 45', 'Keripik titipan, bayar tunai', 0],
        ];

        foreach ($suppliers as [$name, $phone, $address, $note, $paymentTerms]) {
            Supplier::firstOrCreate(['name' => $name], [
                'phone' => $phone,
                'address' => $address,
                'note' => $note,
                'payment_terms' => $paymentTerms,
            ]);
        }

        if (Promotion::exists()) {
            return;
        }

        Promotion::create([
            'name' => 'Happy hour kopi',
            'kind' => Promotion::PERCENT,
            'category' => 'Minuman',
            'percent' => 15,
            'start_time' => '14:00',
            'end_time' => '17:00',
        ]);

        $snack = Product::firstWhere('sku', 'SN-001');

        if ($snack === null) {
            return;
        }

        Promotion::create([
            'name' => 'Keripik beli 2 gratis 1',
            'kind' => Promotion::FREE_ITEMS,
            'product_id' => $snack->id,
            'buy_qty' => 2,
            'free_qty' => 1,
        ]);
        ProductUnit::firstOrCreate(
            ['product_id' => $snack->id, 'name' => 'Pak'],
            ['qty' => 10, 'price' => 110_000],
        );
    }
}
