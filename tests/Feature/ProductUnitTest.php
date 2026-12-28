<?php

namespace Tests\Feature;

use App\Models\OpenBill;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductUnitTest extends TestCase
{
    use RefreshDatabase;

    private Product $noodles;

    private ProductUnit $box;

    protected function setUp(): void
    {
        parent::setUp();

        $this->noodles = Product::create([
            'sku' => 'MI-1', 'barcode' => '899001', 'name' => 'Mi Instan', 'price' => 3500, 'cost' => 2500, 'stock' => 30,
            'wholesale_min_qty' => 24, 'wholesale_price' => 3300, 'is_active' => true,
        ]);
        $this->box = $this->noodles->units()->create(['name' => 'Dus', 'qty' => 24, 'price' => 78000, 'barcode' => '899024']);
    }

    /**
     * @return array<string, mixed>
     */
    private function line(int $qty, bool $box = true): array
    {
        return ['product_id' => $this->noodles->id, 'unit_id' => $box ? $this->box->id : null, 'qty' => $qty];
    }

    public function test_admins_manage_units(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $url = route('products.units.store', $this->noodles);

        $this->post($url, ['name' => 'Lusin', 'qty' => 12, 'price' => 40000])->assertSessionHasNoErrors();
        $this->post($url, ['name' => 'Dus', 'qty' => 24, 'price' => 1])->assertSessionHasErrorsIn('unit', 'name');
        $this->post($url, ['name' => 'Karton', 'qty' => 48, 'price' => 1, 'barcode' => '899001'])->assertSessionHasErrorsIn('unit', 'barcode');

        $this->get(route('products.edit', $this->noodles))->assertOk()->assertSee('Lusin')->assertSee('899024');
        $this->delete(route('products.units.destroy', [$this->noodles, $this->box]))->assertSessionHas('success');
        $this->assertModelMissing($this->box);
    }

    public function test_a_failed_unit_does_not_fill_in_the_product_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $edit = route('products.edit', $this->noodles);

        $this->from($edit)->followingRedirects()
            ->post(route('products.units.store', $this->noodles), ['name' => 'Dus', 'qty' => 24, 'price' => 77777])
            ->assertOk()
            ->assertSee('value="Mi Instan"', false)
            ->assertSee('value="3500"', false)
            ->assertSee('Produk ini sudah punya satuan dengan nama itu.');
    }

    public function test_a_box_takes_its_pieces_from_stock(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('kasir.store'), ['items' => [$this->line(1), $this->line(2, false)], 'cash' => 100000])
            ->assertOk()
            ->assertJsonPath('items.0.name', 'Mi Instan (Dus)')
            // Sisa per biji ikut harga grosir karena totalnya sudah 26 biji.
            ->assertJsonPath('total', 78000 + 2 * 3300);
        $this->assertSame(4, $this->noodles->refresh()->stock);

        $this->postJson(route('kasir.store'), ['items' => [$this->line(1)], 'cash' => 100000])->assertStatus(422);
        $this->assertSame(4, $this->noodles->refresh()->stock);

        $this->actingAs(User::factory()->admin()->create())->post(route('transactions.void', Transaction::sole()), ['void_reason' => 'Salah input', 'reason' => 'Salah input'])->assertSessionHasNoErrors();
        $this->assertSame(30, $this->noodles->refresh()->stock);
    }

    public function test_units_of_another_product_are_refused(): void
    {
        $other = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 5000, 'cost' => 0, 'stock' => 100, 'is_active' => true]);

        $this->actingAs(User::factory()->create())
            ->postJson(route('kasir.store'), ['items' => [['product_id' => $other->id, 'unit_id' => $this->box->id, 'qty' => 1]], 'cash' => 100000])
            ->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }

    public function test_open_bills_keep_their_boxes(): void
    {
        $this->actingAs(User::factory()->create());

        $this->postJson(route('kasir.open-bills.store'), ['order_type' => 'takeaway', 'items' => [$this->line(1), $this->line(3, false)]])
            ->assertSuccessful()
            ->assertJsonPath('open_bill.items.0.unit_id', $this->box->id)
            ->assertJsonPath('open_bill.items.0.unit_qty', 24)
            ->assertJsonPath('open_bill.total', 78000 + 3 * 3300);

        $this->actingAs(User::factory()->admin()->create())
            ->delete(route('products.units.destroy', [$this->noodles, $this->box]))->assertSessionHas('error');

        $bill = OpenBill::sole();
        $this->postJson(route('kasir.store'), ['items' => [$this->line(1), $this->line(3, false)], 'cash' => 100000, 'open_bill_id' => $bill->id])->assertOk();
        $this->assertSame([0, 3], [OpenBill::count(), $this->noodles->refresh()->stock]);
    }

    public function test_the_cashier_screen_lists_units(): void
    {
        $this->actingAs(User::factory()->create())->get(route('kasir'))->assertOk()
            ->assertViewHas('products', fn ($products) => $products->first()['units']->first()['barcode'] === '899024');
    }
}
