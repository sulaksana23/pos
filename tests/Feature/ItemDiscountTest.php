<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ItemDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'category' => 'Minuman',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ], $attributes));
    }

    private function makeSale(User $user, Product $product, int $qty, int $itemDiscount, array $transactionAttributes = [], array $itemAttributes = []): Transaction
    {
        $gross = $product->price * $qty;

        $transaction = Transaction::create(array_merge([
            'receipt_no' => 'TRX-20261217-0001',
            'user_id' => $user->id,
            'subtotal' => $gross,
            'discount' => $itemDiscount,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $gross - $itemDiscount,
            'cash' => $gross - $itemDiscount,
            'change' => 0,
            'payment_method' => 'cash',
            'status' => Transaction::STATUS_COMPLETED,
        ], $transactionAttributes));

        $transaction->created_at = Carbon::parse('2026-12-17 10:00:00');
        $transaction->save();

        $transaction->items()->create(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'cost' => $product->cost,
            'qty' => $qty,
            'subtotal' => $gross,
            'discount' => $itemDiscount,
        ], $itemAttributes));

        $product->decrement('stock', $qty);

        return $transaction;
    }

    public function test_item_discount_is_applied_to_line_and_transaction_total(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        // 2 x 18.000 = 36.000; diskon item 3.000 -> 33.000; PPN 11% = 3.630; total 36.630.
        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'discount' => 3000],
            ],
            'payments' => [
                ['method' => 'cash', 'amount' => 40000],
            ],
            'tax_rate' => 11,
        ]);

        $response->assertOk()
            ->assertJsonPath('subtotal', 36000)
            ->assertJsonPath('discount', 3000)
            ->assertJsonPath('tax', 3630)
            ->assertJsonPath('total', 36630)
            ->assertJsonPath('change', 3370)
            ->assertJsonPath('items.0.subtotal', 36000)
            ->assertJsonPath('items.0.discount', 3000)
            ->assertJsonPath('items.0.net_subtotal', 33000);

        $this->assertDatabaseHas('transactions', [
            'subtotal' => 36000,
            'discount' => 3000,
            'tax' => 3630,
            'total' => 36630,
        ]);
        $this->assertDatabaseHas('transaction_items', [
            'product_id' => $product->id,
            'qty' => 2,
            'subtotal' => 36000,
            'discount' => 3000,
        ]);
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_item_discount_and_transaction_discount_are_combined(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        // Subtotal 36.000; diskon item 2.000; diskon transaksi 1.000 -> 33.000;
        // PPN 10% = 3.300; total 36.300.
        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'discount' => 2000],
            ],
            'cash' => 50000,
            'discount' => 1000,
            'tax_rate' => 10,
        ]);

        $response->assertOk()
            ->assertJsonPath('subtotal', 36000)
            ->assertJsonPath('discount', 3000)
            ->assertJsonPath('tax', 3300)
            ->assertJsonPath('total', 36300)
            ->assertJsonPath('change', 13700);

        $this->assertDatabaseHas('transactions', [
            'discount' => 3000,
            'total' => 36300,
        ]);
        $this->assertDatabaseHas('transaction_items', ['discount' => 2000]);
    }

    public function test_item_discount_cannot_exceed_line_subtotal(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 1, 'discount' => 18001],
            ],
            'cash' => 50000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_transaction_discount_cannot_exceed_subtotal_after_item_discount(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        // Subtotal 36.000; diskon item 5.000 -> sisa 31.000; diskon transaksi 31.001 ditolak.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'discount' => 5000],
            ],
            'cash' => 50000,
            'discount' => 31001,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_duplicate_product_lines_merge_item_discounts(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['stock' => 5]);

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 1, 'discount' => 1000],
                ['product_id' => $product->id, 'qty' => 1, 'discount' => 2000],
            ],
            'cash' => 50000,
        ]);

        $response->assertOk()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.qty', 2)
            ->assertJsonPath('items.0.discount', 3000)
            ->assertJsonPath('subtotal', 36000)
            ->assertJsonPath('discount', 3000)
            ->assertJsonPath('total', 33000);

        $this->assertSame(1, Transaction::firstOrFail()->items()->count());
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_return_allocates_item_discount_proportionally_and_full_return_is_exact(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(['price' => 25000, 'cost' => 10000, 'stock' => 10]);

        // Subtotal 50.000; diskon item 5.000 -> 45.000; PPN 10% = 4.500; total 49.500.
        $transaction = $this->makeSale($kasir, $product, 2, 5000, [
            'receipt_no' => 'TRX-ITEM-DISC-0001',
            'subtotal' => 50000,
            'discount' => 5000,
            'tax_rate' => 10,
            'tax' => 4500,
            'total' => 49500,
            'cash' => 50000,
            'change' => 500,
        ], [
            'price' => 25000,
            'cost' => 10000,
            'subtotal' => 50000,
            'discount' => 5000,
        ]);

        $item = $transaction->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur 1',
            'items' => [$item->id => 1],
        ])->assertSessionHas('success');

        $first = TransactionReturn::with('items')->firstOrFail();
        // Porsi 1/2: diskon item 2.500, PPN 2.250, refund 24.750.
        $this->assertSame(25000, $first->gross_amount);
        $this->assertSame(2500, $first->discount_share);
        $this->assertSame(2250, $first->tax_share);
        $this->assertSame(24750, $first->refund_total);
        $this->assertSame(2500, $first->items->first()->discount_share);

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur sisa',
            'items' => [$item->id => 1],
        ])->assertSessionHas('success');

        $returns = TransactionReturn::with('items')->orderBy('id')->get();
        $this->assertCount(2, $returns);
        $this->assertSame(49500, (int) $returns->sum('refund_total'));
        $this->assertSame(5000, (int) $returns->sum('discount_share'));
        $this->assertSame(4500, (int) $returns->sum('tax_share'));
        $this->assertSame(5000, (int) $returns->sum(fn ($return) => $return->items->sum('discount_share')));
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_reports_and_export_include_item_discount(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(['name' => 'Paket Hemat', 'price' => 50000, 'cost' => 20000, 'stock' => 10]);

        $this->makeSale($kasir, $product, 1, 5000, [
            'receipt_no' => 'TRX-ITEM-REPORT-0001',
            'subtotal' => 50000,
            'discount' => 5000,
            'tax_rate' => 11,
            'tax' => 4950,
            'total' => 49950,
            'cash' => 50000,
            'change' => 50,
        ], [
            'price' => 50000,
            'cost' => 20000,
            'subtotal' => 50000,
            'discount' => 5000,
        ]);

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->assertOk()
            ->assertViewHas('summary', function (array $summary) {
                // Diskon total = diskon item 5.000; laba = (50.000 - 5.000) - 20.000 = 25.000.
                return $summary['discount'] === 5000
                    && $summary['profit'] === 25000
                    && $summary['revenue'] === 49950;
            })
            ->assertViewHas('topProducts', fn ($products) => (int) $products->first()->revenue === 45000
                && (int) $products->first()->profit === 25000);

        $content = $this->actingAs($admin)->get(route('reports.export', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->streamedContent();

        $this->assertStringContainsString('50000,20000,1,5000,50000,25000', $content);
    }

    public function test_receipt_and_transaction_detail_show_item_discount(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(['stock' => 10]);

        $transaction = $this->makeSale($kasir, $product, 2, 3000, [
            'receipt_no' => 'TRX-ITEM-VIEW-0001',
        ], [
            'discount' => 3000,
        ]);

        $this->actingAs($admin)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('Diskon item')
            ->assertSee('- Rp 3.000');

        $this->actingAs($admin)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Diskon item')
            ->assertSee('- Rp 3.000');
    }
}
