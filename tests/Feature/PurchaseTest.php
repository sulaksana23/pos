<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supplier = Supplier::factory()->create(['name' => 'CV Kopi Jaya']);
        $this->product = Product::create([
            'sku' => 'KP-001',
            'name' => 'Biji Kopi 1kg',
            'price' => 150000,
            'cost' => 100000,
            'stock' => 10,
            'stock_alert' => 2,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPurchase(array $overrides = []): Purchase
    {
        $this->actingAs($this->admin)->post(route('purchases.store'), array_merge([
            'supplier_id' => $this->supplier->id,
            'ordered_at' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(),
            'items' => [['product_id' => $this->product->id, 'qty' => 10, 'cost' => 120000]],
        ], $overrides))->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    public function test_creating_purchase_does_not_change_stock_until_received(): void
    {
        $purchase = $this->createPurchase();

        $this->assertSame(Purchase::STATUS_ORDERED, $purchase->status);
        $this->assertSame(1200000, $purchase->total);
        $this->assertMatchesRegularExpression('/^PO-\d{8}-0001$/', $purchase->code);
        $this->assertSame(10, $this->product->fresh()->stock);
    }

    public function test_receiving_adds_stock_and_updates_weighted_average_cost(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin)->post(route('purchases.receipts.store', $purchase))->assertSessionHas('success');

        $product = $this->product->fresh();
        $this->assertSame(20, $product->stock);
        $this->assertSame(110000, (int) $product->cost);
        $this->assertSame(Purchase::STATUS_RECEIVED, $purchase->fresh()->status);

        $adjustment = StockAdjustment::sole();
        $this->assertSame('purchase', $adjustment->reason);
        $this->assertSame(10, $adjustment->qty_change);

        $this->actingAs($this->admin)->post(route('purchases.receipts.store', $purchase))->assertSessionHasErrors('items');
        $this->assertSame(20, $this->product->fresh()->stock);
    }

    public function test_receive_now_option_receives_immediately(): void
    {
        $this->createPurchase(['receive_now' => 1]);

        $this->assertSame(20, $this->product->fresh()->stock);
    }

    public function test_payments_reduce_debt_and_cannot_exceed_outstanding(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin)->post(route('purchases.payments.store', $purchase), [
            'amount' => 500000,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'transfer',
        ])->assertSessionHasNoErrors();

        $this->assertSame(700000, $purchase->fresh()->outstanding());

        $this->actingAs($this->admin)->post(route('purchases.payments.store', $purchase), [
            'amount' => 700001,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'cash',
        ])->assertSessionHasErrors('amount');

        $this->actingAs($this->admin)->post(route('purchases.payments.store', $purchase), [
            'amount' => 700000,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, $purchase->fresh()->outstanding());
        $this->actingAs($this->admin)->get(route('purchases.index', ['unpaid' => 1]))->assertOk()->assertDontSee($purchase->code);
    }

    public function test_cash_supplier_payment_reduces_expected_cash_in_closing(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin)->post(route('purchases.payments.store', $purchase), [
            'amount' => 200000,
            'paid_at' => today()->toDateString(),
            'payment_method' => 'cash',
        ]);

        $this->actingAs($this->admin)->post(route('cash-closings.store'), [
            'date' => today()->toDateString(),
            'opening_cash' => 500000,
            'counted_cash' => 300000,
        ]);

        $this->assertDatabaseHas('cash_closings', ['cash_expenses' => 200000, 'expected_cash' => 300000, 'difference' => 0]);
    }

    public function test_cancel_only_unpaid_ordered_purchase(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin)->post(route('purchases.cancel', $purchase))->assertSessionHas('success');
        $this->assertSame(Purchase::STATUS_CANCELLED, $purchase->fresh()->status);
        $this->assertSame(0, $purchase->fresh()->outstanding());

        $received = $this->createPurchase(['receive_now' => 1]);
        $this->actingAs($this->admin)->post(route('purchases.cancel', $received))->assertSessionHas('error');
    }

    public function test_supplier_with_purchases_cannot_be_deleted_and_kasir_has_no_access(): void
    {
        $this->createPurchase();

        $this->actingAs($this->admin)->delete(route('suppliers.destroy', $this->supplier))->assertSessionHas('error');
        $this->assertModelExists($this->supplier);

        $kasir = User::factory()->create();
        $this->actingAs($kasir)->get(route('purchases.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('suppliers.index'))->assertForbidden();
    }

    public function test_pages_render(): void
    {
        $purchase = $this->createPurchase();

        $this->actingAs($this->admin)->get(route('suppliers.index'))->assertOk()->assertSee('CV Kopi Jaya');
        $this->actingAs($this->admin)->get(route('purchases.create'))->assertOk();
        $this->actingAs($this->admin)->get(route('purchases.show', $purchase))->assertOk()->assertSee('Biji Kopi 1kg');
    }
}
