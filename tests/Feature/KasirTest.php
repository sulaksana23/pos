<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KasirTest extends TestCase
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

    public function test_kasir_page_lists_active_products_only(): void
    {
        $active = $this->makeProduct();
        $inactive = $this->makeProduct(['sku' => 'KP-002', 'name' => 'Produk Mati', 'is_active' => false]);

        $this->actingAs(User::factory()->create())
            ->get(route('kasir'))
            ->assertOk()
            ->assertSee($active->name)
            ->assertDontSee($inactive->name);
    }

    public function test_sale_stores_product_category_snapshot_on_items(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['category' => 'Minuman']);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
        ])->assertOk();

        $this->assertDatabaseHas('transaction_items', [
            'product_id' => $product->id,
            'product_category' => 'Minuman',
        ]);
    }

    public function test_cashier_can_complete_a_transaction_and_stock_is_reduced(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2],
            ],
            'cash' => 50000,
        ]);

        $response->assertOk()
            ->assertJsonPath('total', 36000)
            ->assertJsonPath('cash', 50000)
            ->assertJsonPath('change', 14000)
            ->assertJsonPath('items.0.qty', 2)
            ->assertJsonPath('items.0.subtotal', 36000);

        $this->assertSame(8, $product->fresh()->stock);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'total' => 36000,
            'cash' => 50000,
            'change' => 14000,
        ]);
        $this->assertDatabaseHas('transaction_items', [
            'product_id' => $product->id,
            'product_name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'qty' => 2,
            'subtotal' => 36000,
        ]);

        $response->assertJsonPath('receipt_url', route('transactions.receipt', Transaction::firstOrFail()));
        $response->assertJsonPath('payment_method', 'cash');
        $response->assertJsonPath('payment_method_label', 'Tunai');
    }

    public function test_receipt_numbers_increment_per_day(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $first = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
        ]);
        $second = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
        ]);

        $prefix = 'TRX-'.today()->format('Ymd').'-';
        $first->assertJsonPath('receipt_no', $prefix.'0001');
        $second->assertJsonPath('receipt_no', $prefix.'0002');
        $this->assertSame(2, Transaction::count());
    }

    public function test_insufficient_stock_is_rejected_and_nothing_is_saved(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['stock' => 2]);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 3]],
            'cash' => 100000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_duplicate_product_lines_are_summed_for_stock_check(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['stock' => 5]);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 4],
                ['product_id' => $product->id, 'qty' => 4],
            ],
            'cash' => 200000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_cash_less_than_total_is_rejected(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 1000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_inactive_product_is_rejected(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['is_active' => false]);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_non_cash_payment_uses_exact_amount_and_zero_change(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 1000,
            'payment_method' => 'qris',
        ]);

        $response->assertOk()
            ->assertJsonPath('payment_method', 'qris')
            ->assertJsonPath('payment_method_label', 'QRIS')
            ->assertJsonPath('total', 18000)
            ->assertJsonPath('cash', 18000)
            ->assertJsonPath('change', 0);

        $this->assertDatabaseHas('transactions', [
            'payment_method' => 'qris',
            'total' => 18000,
            'cash' => 18000,
            'change' => 0,
            'status' => 'completed',
        ]);
    }

    public function test_discount_and_tax_are_applied_to_transaction_total(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        // 2 x 18.000 = 36.000; diskon 6.000 -> 30.000; PPN 10% = 3.000; total 33.000.
        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'cash' => 50000,
            'discount' => 6000,
            'tax_rate' => 10,
        ]);

        $response->assertOk()
            ->assertJsonPath('subtotal', 36000)
            ->assertJsonPath('discount', 6000)
            ->assertJsonPath('tax_rate', 10)
            ->assertJsonPath('tax', 3000)
            ->assertJsonPath('total', 33000)
            ->assertJsonPath('cash', 50000)
            ->assertJsonPath('change', 17000);

        $this->assertDatabaseHas('transactions', [
            'subtotal' => 36000,
            'discount' => 6000,
            'tax_rate' => 10,
            'tax' => 3000,
            'total' => 33000,
            'cash' => 50000,
            'change' => 17000,
        ]);
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'discount' => 18001,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_tax_rate_must_be_between_zero_and_hundred(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'tax_rate' => 101,
        ])->assertStatus(422)->assertJsonValidationErrors('tax_rate');

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'tax_rate' => -1,
        ])->assertStatus(422)->assertJsonValidationErrors('tax_rate');

        $this->assertSame(0, Transaction::count());
    }

    public function test_cash_must_cover_total_after_discount_and_tax(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        // Total akhir 36.000 + PPN 10% = 39.600; tunai 38.000 kurang.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'cash' => 38000,
            'tax_rate' => 10,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_split_payment_between_cash_and_qris_is_saved(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payments' => [
                ['method' => 'cash', 'amount' => 20000],
                ['method' => 'qris', 'amount' => 16000],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('total', 36000)
            ->assertJsonPath('cash', 36000)
            ->assertJsonPath('change', 0)
            ->assertJsonPath('payment_method', 'mixed')
            ->assertJsonPath('payment_method_label', 'Gabungan')
            ->assertJsonPath('payments.0.method', 'cash')
            ->assertJsonPath('payments.0.amount', 20000)
            ->assertJsonPath('payments.1.method', 'qris')
            ->assertJsonPath('payments.1.amount', 16000)
            ->assertJsonPath('payments.1.method_label', 'QRIS');

        $transaction = Transaction::firstOrFail();
        $this->assertSame('mixed', $transaction->payment_method);
        $this->assertSame(2, $transaction->payments()->count());
        $this->assertDatabaseHas('transaction_payments', ['transaction_id' => $transaction->id, 'method' => 'cash', 'amount' => 20000]);
        $this->assertDatabaseHas('transaction_payments', ['transaction_id' => $transaction->id, 'method' => 'qris', 'amount' => 16000]);

        $this->actingAs($user)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('Tunai')
            ->assertSee('QRIS')
            ->assertSee('20.000')
            ->assertSee('16.000');

        $this->actingAs($user)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Gabungan')
            ->assertSee('QRIS');
    }

    public function test_split_payment_with_cash_overpay_returns_change(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payments' => [
                ['method' => 'cash', 'amount' => 30000],
                ['method' => 'transfer', 'amount' => 10000],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('total', 36000)
            ->assertJsonPath('cash', 40000)
            ->assertJsonPath('change', 4000)
            ->assertJsonPath('payment_method', 'mixed');

        $this->assertDatabaseHas('transactions', [
            'payment_method' => 'mixed',
            'cash' => 40000,
            'change' => 4000,
        ]);
    }

    public function test_split_payment_rejects_insufficient_total(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payments' => [
                ['method' => 'cash', 'amount' => 10000],
                ['method' => 'qris', 'amount' => 15000],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertDatabaseCount('transaction_payments', 0);
    }

    public function test_split_payment_rejects_non_cash_exceeding_total(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2]],
            'payments' => [
                ['method' => 'qris', 'amount' => 40000],
            ],
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
    }

    public function test_split_payment_validation_errors(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payments' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('payments');

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'bitcoin', 'amount' => 18000],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('payments.0.method');

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payments' => [
                ['method' => 'cash', 'amount' => 0],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('payments.0.amount');

        $this->assertSame(0, Transaction::count());
    }

    public function test_invalid_payment_method_is_rejected(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'payment_method' => 'bitcoin',
        ])->assertStatus(422)->assertJsonValidationErrors('payment_method');

        $this->assertSame(0, Transaction::count());
    }

    public function test_validation_rejects_empty_cart(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('kasir.store'), ['items' => [], 'cash' => 10000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }
}
