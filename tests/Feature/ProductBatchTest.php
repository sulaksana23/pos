<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ExpiryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProductBatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-26 03:00:00'));
    }

    private function milk(int $stock): Product
    {
        return Product::create(['sku' => 'SUSU', 'name' => 'Susu', 'price' => 10000, 'cost' => 6000, 'stock' => $stock]);
    }

    private function batch(Product $product, string $expiresAt, int $qty): ProductBatch
    {
        return ProductBatch::create(['product_id' => $product->id, 'expires_at' => $expiresAt, 'qty' => $qty]);
    }

    public function test_sold_stock_comes_off_the_oldest_date_first(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->milk(15);
        $this->batch($product, '2026-12-20', 10);
        $this->batch($product, '2027-01-10', 10);
        $left = fn () => app(ExpiryService::class)->remaining()
            ->map(fn (ProductBatch $batch) => [$batch->getAttribute('remaining'), $batch->getAttribute('days_left')])
            ->all();

        $this->assertSame([[5, -6], [10, 15]], $left());

        $this->actingAs($admin)->get(route('expiry.index'))->assertOk()->assertSee('Lewat 6 hari')->assertSee('15 hari lagi');
        $this->get(route('dashboard'))->assertSee('1 stok sudah kedaluwarsa, 1 stok akan kedaluwarsa dalam 30 hari');
        $this->assertTrue($this->get(route('kasir'))->viewData('products')[0]['has_expired']);
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee('sudah kedaluwarsa');

        $product->update(['stock' => 8]);
        $this->assertSame([[8, 15]], $left());
    }

    public function test_discarding_a_batch_takes_it_out_of_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->milk(15);
        $old = $this->batch($product, '2026-12-20', 10);
        $this->batch($product, '2027-01-10', 10);

        $this->actingAs($admin)->post(route('expiry.discard', $old), ['qty' => 6])->assertSessionHasErrors('qty');
        $this->assertSame(15, $product->refresh()->stock);

        $this->post(route('expiry.discard', $old), ['qty' => 5])->assertRedirect(route('expiry.index'));
        $this->assertSame(10, $product->refresh()->stock);
        $this->assertSame(1, ProductBatch::count());
        $this->assertDatabaseHas(StockAdjustment::class, ['reason' => 'expired', 'qty_change' => -5]);
    }

    public function test_receiving_goods_records_their_expiry(): void
    {
        $admin = User::factory()->admin()->create();
        $supplier = Supplier::factory()->create();
        $product = $this->milk(2);
        $this->batch($product, '2026-12-20', 10);

        $this->actingAs($admin)->post(route('purchases.store'), [
            'supplier_id' => $supplier->id,
            'ordered_at' => '2026-12-26',
            'items' => [['product_id' => $product->id, 'qty' => 12, 'cost' => 6000, 'expires_at' => '2027-02-01']],
        ])->assertSessionHasNoErrors();

        $purchase = Purchase::with('items')->firstOrFail();
        $this->get(route('purchases.show', $purchase))->assertSee('2027-02-01');
        $this->post(route('purchases.receipts.store', $purchase), ['expires' => [$purchase->items[0]->id => '2027-03-01']])->assertSessionHasNoErrors();

        $batches = ProductBatch::orderBy('expires_at')->get();
        $this->assertSame(14, $product->refresh()->stock);
        $this->assertSame([2, 12], $batches->pluck('qty')->all());
        $this->assertSame('2027-03-01', $batches[1]->expires_at->toDateString());
        $this->assertSame($purchase->id, $batches[1]->purchase_id);
    }

    public function test_existing_stock_can_be_dated_once(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->milk(10);
        $form = fn (int $qty) => ['product_id' => $product->id, 'qty' => $qty, 'expires_at' => '2027-01-31'];

        $this->actingAs(User::factory()->create())->get(route('expiry.index'))->assertForbidden();
        $this->actingAs($admin)->post(route('expiry.store'), $form(7))->assertSessionHasNoErrors();
        $this->post(route('expiry.store'), $form(4))->assertSessionHasErrors('qty');

        $this->delete(route('expiry.destroy', ProductBatch::firstOrFail()))->assertRedirect(route('expiry.index'));
        $this->assertSame(10, $product->refresh()->stock);
        $this->assertSame(0, ProductBatch::count());
    }
}
