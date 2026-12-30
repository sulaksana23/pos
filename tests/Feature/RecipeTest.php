<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\RecipeItem;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecipeTest extends TestCase
{
    use RefreshDatabase;

    private Product $latte;

    private Product $beans;

    private Product $milk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->latte = Product::create(['sku' => 'LT', 'name' => 'Latte', 'price' => 25000, 'cost' => 1, 'stock' => 0, 'is_active' => true]);
        $this->beans = Product::create(['sku' => 'BJ', 'name' => 'Biji kopi', 'price' => 0, 'cost' => 200, 'stock' => 100, 'is_active' => true, 'is_ingredient' => true, 'unit_name' => 'gram']);
        $this->milk = Product::create(['sku' => 'SU', 'name' => 'Susu', 'price' => 0, 'cost' => 20, 'stock' => 1000, 'is_active' => true, 'is_ingredient' => true, 'unit_name' => 'ml']);
        RecipeItem::create(['product_id' => $this->latte->id, 'ingredient_id' => $this->beans->id, 'qty' => 18]);
        RecipeItem::create(['product_id' => $this->latte->id, 'ingredient_id' => $this->milk->id, 'qty' => 150]);
        $this->actingAs(User::factory()->admin()->create());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function sale(Product $product, int $qty, array $extra = []): array
    {
        return ['items' => [['product_id' => $product->id, 'qty' => $qty]], 'cash' => 1000000, ...$extra];
    }

    /**
     * @return array<int, int>
     */
    private function stocks(): array
    {
        return [$this->latte->refresh()->stock, $this->beans->refresh()->stock, $this->milk->refresh()->stock];
    }

    public function test_a_sale_uses_the_ingredients_and_their_cost_and_a_void_gives_them_back(): void
    {
        // 100 gram cukup untuk 5 porsi, susunya untuk 6.
        $this->get(route('kasir'))->assertOk()->assertViewHas('products', fn ($products) => $products->pluck('stock', 'name')->all() === ['Latte' => 5]);

        $this->postJson(route('kasir.store'), $this->sale($this->latte, 6))->assertStatus(422)
            ->assertJsonPath('message', 'Bahan Biji kopi tidak cukup (perlu 108, tersisa 100).');
        $this->postJson(route('kasir.store'), $this->sale($this->beans, 1))->assertStatus(422);
        $this->assertSame([0, 100, 1000], $this->stocks());

        $this->postJson(route('kasir.store'), $this->sale($this->latte, 2))->assertOk();
        $this->assertSame([0, 64, 700], $this->stocks());
        $sale = Transaction::with('items')->sole();
        $this->assertSame(18 * 200 + 150 * 20, $sale->items[0]->cost);

        $this->post(route('transactions.returns.store', $sale), ['reason' => 'Tumpah', 'items' => [$sale->items[0]->id => 1]])->assertSessionHasNoErrors();
        $this->assertSame([0, 82, 850], $this->stocks());

        $this->postJson(route('kasir.store'), $this->sale($this->latte, 1))->assertOk();
        $this->post(route('transactions.void', Transaction::latest('id')->first()), ['reason' => 'Salah'])->assertSessionHasNoErrors();
        $this->assertSame([0, 82, 850], $this->stocks());
    }

    public function test_an_offline_sale_may_use_more_than_the_stock(): void
    {
        $this->postJson(route('kasir.store'), $this->sale($this->latte, 6, ['sold_at' => now()->subHour()->toISOString()]))->assertOk();
        $this->assertSame([0, -8, 100], $this->stocks());
        $this->assertDatabaseHas('activity_logs', ['action' => 'transaction.offline_review']);
    }

    public function test_ingredients_not_dishes_run_low(): void
    {
        $this->beans->update(['stock' => 3]);
        $this->assertSame(['Biji kopi'], $this->app->make(StockService::class)->low()->pluck('name')->all());
    }

    public function test_admins_manage_the_recipe(): void
    {
        $tea = Product::create(['sku' => 'TH', 'name' => 'Teh', 'price' => 5000, 'cost' => 0, 'stock' => 0, 'is_active' => true]);
        $add = fn (Product $product, int $ingredient) => $this->post(route('products.recipe-items.store', $product), ['ingredient_id' => $ingredient, 'qty' => 5]);

        $add($tea, $this->latte->id)->assertSessionHasErrorsIn('recipe', ['ingredient_id' => 'Pilih bahan baku.']);
        $add($this->milk, $this->beans->id)->assertSessionHasErrorsIn('recipe', ['ingredient_id' => 'Bahan baku tidak bisa punya resep.']);
        $add($tea, $this->milk->id)->assertSessionHasNoErrors();
        $add($tea, $this->milk->id)->assertSessionHasErrorsIn('recipe', ['ingredient_id']);
        $this->get(route('products.edit', $tea))->assertOk()->assertSee('Resep')->assertSee('Rp 100');
        $this->get(route('products.index'))->assertOk()->assertSee('porsi dari bahan');

        $this->delete(route('products.destroy', $this->milk))->assertSessionHas('error');
        $this->delete(route('products.recipe-items.destroy', [$this->latte, $tea->recipeItems()->sole()]))->assertNotFound();
        $this->delete(route('products.recipe-items.destroy', [$tea, $tea->recipeItems()->sole()]))->assertRedirect();
        $this->assertSame(0, $tea->recipeItems()->count());

        $this->put(route('products.update', $this->latte), ['sku' => 'LT', 'name' => 'Latte', 'price' => 1, 'stock' => 0, 'is_ingredient' => 1])->assertSessionHasErrors('is_ingredient');
        $this->actingAs(User::factory()->create())->post(route('products.recipe-items.store', $tea), [])->assertForbidden();
    }
}
