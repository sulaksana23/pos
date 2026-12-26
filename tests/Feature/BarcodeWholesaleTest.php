<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Support\Barcode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BarcodeWholesaleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function form(string $sku, array $extra = []): array
    {
        return ['sku' => $sku, 'name' => 'Sabun', 'price' => 5000, 'stock' => 100, 'is_active' => 1, ...$extra];
    }

    public function test_barcode_is_unique_and_wholesale_terms_come_in_pairs(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('products.store'), $this->form('SBN-1', [
            'barcode' => '8991234567890', 'wholesale_min_qty' => 12, 'wholesale_price' => 4500,
        ]))->assertSessionHasNoErrors();

        foreach ([
            'barcode' => [['barcode' => '8991234567890'], ['barcode' => 'ada spasi']],
            'wholesale_price' => [['wholesale_min_qty' => 12], ['wholesale_min_qty' => 12, 'wholesale_price' => 5000]],
            'wholesale_min_qty' => [['wholesale_price' => 4500]],
        ] as $field => $cases) {
            foreach ($cases as $extra) {
                $this->actingAs($admin)->post(route('products.store'), $this->form('SBN-2', $extra))->assertSessionHasErrors($field);
            }
        }

        $this->actingAs($admin)->post(route('products.store'), $this->form('SBN-2', ['barcode' => '']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->get(route('products.index', ['q' => '899123']))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->total() === 1);
    }

    public function test_label_page_uses_barcode_or_sku(): void
    {
        Product::create($this->form('SBN-1', ['barcode' => '8991234567890']));
        Product::create($this->form('SBN-2', ['name' => 'Teh']));

        $this->actingAs(User::factory()->create())->get(route('products.labels'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('products.labels'))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->pluck('code')->all() === ['8991234567890', 'SBN-2']);

        $this->assertNull(Barcode::svg('Café'));
    }

    public function test_wholesale_price_applies_once_quantity_is_reached(): void
    {
        $product = Product::create($this->form('SBN-1', ['wholesale_min_qty' => 12, 'wholesale_price' => 4500]));
        $kasir = User::factory()->create();

        foreach ([
            55000 => [['product_id' => $product->id, 'qty' => 11]],
            54000 => [['product_id' => $product->id, 'qty' => 6], ['product_id' => $product->id, 'qty' => 6, 'note' => 'Dipisah']],
        ] as $total => $items) {
            $this->actingAs($kasir)->postJson(route('kasir.store'), ['items' => $items, 'cash' => 60000])
                ->assertOk()
                ->assertJsonPath('total', $total);
        }

        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $product->id, 'qty' => 12]],
        ])->assertSuccessful()->assertJsonPath('open_bill.items.0.price', 4500);
    }
}
