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

    public function test_validation_rejects_empty_cart(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson(route('kasir.store'), ['items' => [], 'cash' => 10000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }
}
