<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductTest extends TestCase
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

    public function test_kasir_can_view_product_list(): void
    {
        $product = $this->makeProduct();

        $this->actingAs(User::factory()->create())
            ->get(route('products.index'))
            ->assertOk()
            ->assertSee($product->name);
    }

    public function test_product_list_can_be_filtered_by_category(): void
    {
        $this->makeProduct(['sku' => 'KP-001', 'name' => 'Kopi Susu', 'category' => 'Minuman']);
        $this->makeProduct(['sku' => 'MK-001', 'name' => 'Roti Bakar', 'category' => 'Makanan']);
        $this->makeProduct(['sku' => 'SN-001', 'name' => 'Keripik', 'category' => null]);
        Category::factory()->create(['name' => 'Minuman']);
        Category::factory()->create(['name' => 'Makanan']);

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('products.index', ['category' => 'Minuman']))
            ->assertOk()
            ->assertSee('Kopi Susu')
            ->assertDontSee('Roti Bakar')
            ->assertDontSee('Keripik')
            ->assertViewHas('categories', fn ($categories) => $categories->all() === ['Makanan', 'Minuman']);

        // Pencarian dan filter kategori bisa digabung.
        $this->actingAs($admin)->get(route('products.index', ['category' => 'Makanan', 'q' => 'Roti']))
            ->assertOk()
            ->assertSee('Roti Bakar')
            ->assertDontSee('Kopi Susu');
    }

    public function test_kasir_cannot_create_update_or_delete_products(): void
    {
        $product = $this->makeProduct();
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('products.create'))->assertForbidden();
        $this->actingAs($kasir)->post(route('products.store'), [
            'sku' => 'KP-002',
            'name' => 'Teh',
            'price' => 5000,
            'stock' => 5,
        ])->assertForbidden();
        $this->actingAs($kasir)->put(route('products.update', $product), [
            'sku' => 'KP-001',
            'name' => 'Diubah',
            'price' => 5000,
            'stock' => 5,
        ])->assertForbidden();
        $this->actingAs($kasir)->delete(route('products.destroy', $product))->assertForbidden();

        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Kopi Susu']);
    }

    public function test_admin_can_create_update_and_delete_unused_product(): void
    {
        $admin = User::factory()->admin()->create();
        Category::factory()->create(['name' => 'Minuman']);

        $this->actingAs($admin)->post(route('products.store'), [
            'sku' => 'KP-002',
            'name' => 'Teh Manis',
            'category' => 'Minuman',
            'price' => 8000,
            'cost' => 3000,
            'stock' => 12,
            'stock_alert' => 2,
            'is_active' => 1,
        ])->assertRedirect(route('products.index'));

        $product = Product::where('sku', 'KP-002')->firstOrFail();
        $this->assertTrue($product->is_active);

        $this->actingAs($admin)->put(route('products.update', $product), [
            'sku' => 'KP-002',
            'name' => 'Teh Manis Dingin',
            'price' => 9000,
            'cost' => 3000,
            'stock' => 12,
            'stock_alert' => 2,
            'is_active' => 0,
        ])->assertRedirect(route('products.index'));

        $product->refresh();
        $this->assertSame('Teh Manis Dingin', $product->name);
        $this->assertFalse($product->is_active);

        $this->actingAs($admin)->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_product_with_transactions_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct();

        $transaction = Transaction::create([
            'receipt_no' => 'TRX-TEST-0001',
            'user_id' => $admin->id,
            'total' => 18000,
            'cash' => 20000,
            'change' => 2000,
        ]);
        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'qty' => 1,
            'subtotal' => 18000,
        ]);

        $this->actingAs($admin)->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }
}
