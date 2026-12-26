<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use App\Support\StoreClock;
use Illuminate\Database\Seeder;

class DemoTransactionSeeder extends Seeder
{
    /**
     * Buat transaksi contoh 7 hari terakhir supaya dashboard terisi.
     */
    public function run(): void
    {
        $products = Product::where('is_active', true)->where('stock', '>', 0)->get();

        if ($products->isEmpty()) {
            $this->command?->warn('Tidak ada produk aktif — seeder demo dilewati.');

            return;
        }

        $user = User::firstOrFail();

        foreach (range(6, 0) as $daysAgo) {
            $date = StoreClock::today()->subDays($daysAgo);
            $existing = Transaction::whereBetween('created_at', StoreClock::range($date))->count();
            $trxCount = $daysAgo === 0 ? 4 : 5;

            if ($existing >= $trxCount) {
                continue;
            }

            $sequence = $existing + 1;

            for ($i = $existing; $i < $trxCount; $i++) {
                $picked = $products->random(min($products->count(), rand(1, 3)));
                $items = [];
                $total = 0;

                foreach ($picked as $product) {
                    if ($product->stock < 1) {
                        continue;
                    }

                    $qty = min($product->stock, rand(1, 4));
                    $items[] = ['product' => $product, 'qty' => $qty];
                    $total += $product->price * $qty;
                }

                if ($total === 0) {
                    continue;
                }

                $orderType = ['dine_in', 'dine_in', 'dine_in', 'takeaway', 'delivery'][rand(0, 4)];
                $paymentMethod = ['cash', 'cash', 'qris', 'transfer', 'card'][rand(0, 4)];
                $cash = $paymentMethod === 'cash'
                    ? (int) (ceil($total / 5000) * 5000) + [0, 0, 5000, 10000][rand(0, 3)]
                    : $total;

                $createdAt = StoreClock::startOf($date)->addHours(rand(8, 20))->addMinutes(rand(0, 59));

                $transaction = Transaction::create([
                    'receipt_no' => 'TRX-'.$date->format('Ymd').'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
                    'user_id' => $user->id,
                    'subtotal' => $total,
                    'discount' => 0,
                    'tax_rate' => 0,
                    'tax' => 0,
                    'total' => $total,
                    'cash' => $cash,
                    'change' => $cash - $total,
                    'payment_method' => $paymentMethod,
                    'order_type' => $orderType,
                    'table_number' => $orderType === 'dine_in' ? (string) rand(1, 12) : null,
                    'customer_name' => $orderType === 'delivery' ? ['Budi', 'Sari', 'Made', 'Ketut', 'Ayu'][rand(0, 4)] : null,
                    'order_note' => rand(0, 5) === 0 ? 'Tanpa sambal' : null,
                    'status' => Transaction::STATUS_COMPLETED,
                ]);

                $transaction->created_at = $createdAt;
                $transaction->updated_at = $createdAt;
                $transaction->save();

                $transaction->payments()->create([
                    'method' => $paymentMethod,
                    'amount' => $cash,
                ]);

                foreach ($items as $item) {
                    $transaction->items()->create([
                        'product_id' => $item['product']->id,
                        'product_name' => $item['product']->name,
                        'price' => $item['product']->price,
                        'cost' => $item['product']->cost,
                        'qty' => $item['qty'],
                        'subtotal' => $item['product']->price * $item['qty'],
                    ]);

                    $item['product']->decrement('stock', $item['qty']);
                }

                $sequence++;
            }
        }

        $this->command?->info('Transaksi demo dibuat: '.Transaction::count().' total transaksi.');
    }
}
