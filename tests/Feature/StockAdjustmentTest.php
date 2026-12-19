<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ], $attributes));
    }

    public function test_admin_can_add_stock_and_history_is_recorded(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Toko']);
        $product = $this->makeProduct(['stock' => 10]);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'add',
            'qty' => 5,
            'reason' => 'restock',
            'note' => ' Kiriman supplier ',
        ])->assertRedirect(route('stock-adjustments.index'))
            ->assertSessionHas('success');

        $this->assertSame(15, $product->fresh()->stock);

        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame($product->id, $adjustment->product_id);
        $this->assertSame($admin->id, $adjustment->user_id);
        $this->assertSame(10, $adjustment->qty_before);
        $this->assertSame(5, $adjustment->qty_change);
        $this->assertSame(15, $adjustment->qty_after);
        $this->assertSame('restock', $adjustment->reason);
        $this->assertSame('Kiriman supplier', $adjustment->note);
    }

    public function test_admin_can_subtract_stock_but_not_below_zero(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['stock' => 10]);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'subtract',
            'qty' => 3,
            'reason' => 'damaged',
        ])->assertRedirect(route('stock-adjustments.index'));

        $this->assertSame(7, $product->fresh()->stock);
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(-3, $adjustment->qty_change);
        $this->assertSame(7, $adjustment->qty_after);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'subtract',
            'qty' => 100,
            'reason' => 'lost',
        ])->assertSessionHasErrors('qty');

        $this->assertSame(7, $product->fresh()->stock);
        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_set_mode_uses_physical_count_as_new_stock(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['stock' => 10]);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'set',
            'qty' => 4,
            'reason' => 'stock_opname',
        ])->assertRedirect(route('stock-adjustments.index'));

        $this->assertSame(4, $product->fresh()->stock);
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(-6, $adjustment->qty_change);
        $this->assertSame(4, $adjustment->qty_after);
    }

    public function test_no_op_adjustment_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['stock' => 10]);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'set',
            'qty' => 10,
            'reason' => 'stock_opname',
        ])->assertSessionHasErrors('qty');

        $this->assertSame(0, StockAdjustment::count());

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'add',
            'qty' => 0,
            'reason' => 'other',
        ])->assertSessionHasErrors('qty');

        $this->assertSame(0, StockAdjustment::count());
    }

    public function test_validation_rejects_invalid_payload(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => 99999,
            'mode' => 'wrong',
            'qty' => -1,
            'reason' => 'unknown',
        ])->assertSessionHasErrors(['product_id', 'mode', 'qty', 'reason']);
    }

    public function test_kasir_cannot_access_stock_adjustments(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($kasir)->get(route('stock-adjustments.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('stock-adjustments.create'))->assertForbidden();
        $this->actingAs($kasir)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'add',
            'qty' => 1,
            'reason' => 'other',
        ])->assertForbidden();
    }

    public function test_product_with_stock_adjustment_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct();

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $product->id,
            'mode' => 'add',
            'qty' => 2,
            'reason' => 'restock',
        ])->assertRedirect(route('stock-adjustments.index'));

        $this->actingAs($admin)->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_history_can_be_viewed_searched_and_summarized(): void
    {
        $admin = User::factory()->admin()->create();
        $kopi = $this->makeProduct(['sku' => 'KP-001', 'name' => 'Kopi Susu']);
        $teh = $this->makeProduct(['sku' => 'TH-001', 'name' => 'Teh Manis', 'stock' => 5]);

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $kopi->id, 'mode' => 'add', 'qty' => 4, 'reason' => 'restock',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('stock-adjustments.store'), [
            'product_id' => $teh->id, 'mode' => 'subtract', 'qty' => 2, 'reason' => 'damaged',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->get(route('stock-adjustments.index'))
            ->assertOk()
            ->assertSee('Kopi Susu')
            ->assertSee('Teh Manis')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 2
                && $summary['in'] === 4
                && $summary['out'] === 2);

        $this->actingAs($admin)->get(route('stock-adjustments.index', ['q' => 'Kopi']))
            ->assertOk()
            ->assertSee('Kopi Susu')
            ->assertDontSee('Teh Manis');
    }

    public function test_editing_product_stock_from_product_form_is_recorded_as_adjustment(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct(['stock' => 10]);

        $payload = [
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 15,
            'stock_alert' => 3,
            'is_active' => 1,
        ];

        $this->actingAs($admin)->put(route('products.update', $product), $payload)
            ->assertRedirect(route('products.index'));

        $this->assertSame(15, $product->fresh()->stock);
        $this->assertSame(1, StockAdjustment::count());

        $adjustment = StockAdjustment::firstOrFail();
        $this->assertSame(10, $adjustment->qty_before);
        $this->assertSame(5, $adjustment->qty_change);
        $this->assertSame(15, $adjustment->qty_after);
        $this->assertSame('other', $adjustment->reason);
        $this->assertSame('Diubah lewat form edit produk', $adjustment->note);

        // Simpan ulang tanpa perubahan stok tidak menambah riwayat.
        $this->actingAs($admin)->put(route('products.update', $product), $payload)
            ->assertRedirect(route('products.index'));

        $this->assertSame(1, StockAdjustment::count());
    }
}
