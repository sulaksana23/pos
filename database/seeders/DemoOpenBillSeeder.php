<?php

namespace Database\Seeders;

use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\User;
use App\Services\KitchenTicketService;
use Illuminate\Database\Seeder;

class DemoOpenBillSeeder extends Seeder
{
    /**
     * Buat contoh pesanan terbuka (belum dibayar) agar layar kasir
     * langsung memperlihatkan fitur pesanan berjalan.
     */
    public function run(KitchenTicketService $kitchen): void
    {
        if (OpenBill::exists()) {
            return;
        }

        $user = User::firstOrFail();
        $products = Product::where('is_active', true)->get()->keyBy('sku');

        $samples = [
            [
                'order_type' => 'dine_in',
                'table_number' => '5',
                'customer_name' => null,
                'note' => 'Satu tanpa gula',
                'items' => [
                    ['sku' => 'KP-001', 'qty' => 2, 'note' => 'Tanpa gula'],
                    ['sku' => 'MK-001', 'qty' => 1, 'note' => null],
                ],
            ],
            [
                'order_type' => 'dine_in',
                'table_number' => '9',
                'customer_name' => 'Budi',
                'note' => null,
                'items' => [
                    ['sku' => 'KP-003', 'qty' => 1, 'note' => 'Extra shot'],
                    ['sku' => 'MK-003', 'qty' => 1, 'note' => null],
                    ['sku' => 'AT-001', 'qty' => 2, 'note' => null],
                ],
            ],
        ];

        foreach ($samples as $sample) {
            $bill = OpenBill::create([
                'code' => OpenBill::nextCode(),
                'order_type' => $sample['order_type'],
                'table_number' => $sample['table_number'],
                'customer_name' => $sample['customer_name'],
                'note' => $sample['note'],
                'user_id' => $user->id,
            ]);

            foreach ($sample['items'] as $row) {
                $product = $products->get($row['sku']);

                if (! $product) {
                    continue;
                }

                $bill->items()->create([
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'product_category' => $product->category,
                    'price' => $product->price,
                    'qty' => $row['qty'],
                    'discount' => 0,
                    'note' => $row['note'],
                ]);
            }
        }

        // Tiket dapur untuk tiap pesanan terbuka; satu dibuat sedang dimasak agar layar dapur hidup.
        $bills = OpenBill::with('items')->orderBy('id')->get();
        $tickets = $bills->map(fn (OpenBill $bill) => $kitchen->syncForOpenBill($bill))->filter();

        if ($tickets->isNotEmpty()) {
            $tickets->first()->transitionTo(KitchenTicket::STATUS_COOKING);
        }

        $this->command?->info('Pesanan terbuka demo dibuat: '.OpenBill::count().' pesanan, '.KitchenTicket::count().' tiket dapur.');
    }
}
