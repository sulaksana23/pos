<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeProduct(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'SKU-'.fake()->unique()->numerify('###'),
            'name' => 'Produk',
            'category' => null,
            'price' => 10000,
            'cost' => 5000,
            'stock' => 10,
            'stock_alert' => 2,
            'is_active' => true,
        ], $overrides));
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(array $overrides = []): array
    {
        return array_merge([
            'sku' => 'NEW-001',
            'name' => 'Produk Baru',
            'price' => 12000,
            'cost' => 6000,
            'stock' => 5,
            'stock_alert' => 1,
            'is_active' => 1,
        ], $overrides);
    }

    public function test_kasir_cannot_manage_categories(): void
    {
        $kasir = User::factory()->create(['role' => User::ROLE_KASIR]);

        $this->actingAs($kasir)->get(route('categories.index'))->assertForbidden();
        $this->actingAs($kasir)->post(route('categories.store'), ['name' => 'Minuman'])->assertForbidden();
    }

    public function test_admin_can_create_category_and_name_is_unique(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('categories.store'), ['name' => '  Minuman ', 'is_active' => 1])
            ->assertRedirect(route('categories.index'));
        $this->assertDatabaseHas('categories', ['name' => 'Minuman', 'is_active' => true]);

        $this->actingAs($admin)->post(route('categories.store'), ['name' => 'Minuman'])
            ->assertSessionHasErrors('name');
        $this->assertSame(1, Category::count());

        $this->actingAs($admin)->get(route('categories.index'))->assertOk()->assertSee('Minuman');
    }

    public function test_renaming_category_updates_its_products(): void
    {
        $category = Category::factory()->create(['name' => 'Minumn']);
        $product = $this->makeProduct(['category' => 'Minumn']);

        $this->actingAs($this->admin())->put(route('categories.update', $category), ['name' => 'Minuman', 'is_active' => 1])
            ->assertRedirect(route('categories.index'));

        $this->assertSame('Minuman', $category->fresh()->name);
        $this->assertSame('Minuman', $product->fresh()->category);
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        $used = Category::factory()->create(['name' => 'Makanan']);
        $unused = Category::factory()->create(['name' => 'Kosong']);
        $this->makeProduct(['category' => 'Makanan']);
        $admin = $this->admin();

        $this->actingAs($admin)->delete(route('categories.destroy', $used))->assertSessionHas('error');
        $this->assertModelExists($used);

        $this->actingAs($admin)->delete(route('categories.destroy', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);
    }

    public function test_product_category_must_be_an_active_master_category(): void
    {
        Category::factory()->create(['name' => 'Minuman']);
        Category::factory()->inactive()->create(['name' => 'Lama']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.store'), $this->productPayload(['category' => 'Minumn']))
            ->assertSessionHasErrors('category');
        $this->actingAs($admin)->post(route('products.store'), $this->productPayload(['category' => 'Lama']))
            ->assertSessionHasErrors('category');

        $this->actingAs($admin)->post(route('products.store'), $this->productPayload(['category' => 'Minuman']))
            ->assertRedirect(route('products.index'));
        $this->assertDatabaseHas('products', ['sku' => 'NEW-001', 'category' => 'Minuman']);
    }

    public function test_product_can_keep_its_inactive_category_on_update(): void
    {
        Category::factory()->inactive()->create(['name' => 'Lama']);
        $product = $this->makeProduct(['sku' => 'OLD-001', 'category' => 'Lama']);

        $this->actingAs($this->admin())->put(route('products.update', $product), $this->productPayload([
            'sku' => 'OLD-001',
            'category' => 'Lama',
            'name' => 'Nama Baru',
        ]))->assertRedirect(route('products.index'));

        $this->assertSame('Nama Baru', $product->fresh()->name);
    }

    public function test_product_form_lists_active_categories(): void
    {
        Category::factory()->create(['name' => 'Minuman']);
        Category::factory()->inactive()->create(['name' => 'Arsip']);

        $this->actingAs($this->admin())->get(route('products.create'))
            ->assertOk()
            ->assertSee('<option value="Minuman"', false)
            ->assertDontSee('<option value="Arsip"', false);
    }
}
