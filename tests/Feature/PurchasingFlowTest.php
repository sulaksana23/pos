<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Purchase;
use App\Models\StockAdjustment;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CashFlowReportService;
use App\Support\StoreClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penerimaan bertahap, retur ke supplier, uang kembali, ubah PO, satuan dus, tempo, dan usulan belanja.
 */
class PurchasingFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Supplier $supplier;

    private Product $noodles;

    private ProductUnit $box;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->supplier = Supplier::factory()->create(['payment_terms' => 14, 'phone' => '081234567890']);
        $this->noodles = Product::create([
            'sku' => 'MI-1', 'name' => 'Mi Instan', 'price' => 3500, 'cost' => 2000, 'stock' => 10, 'stock_alert' => 5, 'is_active' => true,
        ]);
        $this->box = $this->noodles->units()->create(['name' => 'Dus', 'qty' => 24, 'price' => 78000]);
        $this->actingAs($this->admin);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function order(array $overrides = []): Purchase
    {
        $this->post(route('purchases.store'), [
            'supplier_id' => $this->supplier->id,
            'ordered_at' => StoreClock::today()->toDateString(),
            'items' => [['product_id' => $this->noodles->id, 'unit_id' => $this->box->id, 'qty' => 2, 'cost' => 60000]],
            ...$overrides,
        ])->assertSessionHasNoErrors();

        return Purchase::latest('id')->firstOrFail();
    }

    private function pay(Purchase $purchase, int $amount, string $route = 'purchases.payments.store'): void
    {
        $this->post(route($route, $purchase), [
            'amount' => $amount, 'paid_at' => StoreClock::today()->toDateString(), 'payment_method' => 'cash',
        ])->assertSessionHasNoErrors();
    }

    public function test_boxes_are_stored_as_pieces_and_terms_set_the_due_date(): void
    {
        $purchase = $this->order();
        $item = $purchase->items->sole();

        $this->assertSame([48, 2500, 120000, 24, 'Dus'], [$item->qty, $item->cost, $item->subtotal, $item->unit_qty, $item->unit_name]);
        $this->assertSame('2 Dus (48)', $item->qtyLabel(48));
        $this->assertSame(StoreClock::today()->addDays(14)->toDateString(), $purchase->due_date->toDateString());
    }

    public function test_goods_can_arrive_in_parts(): void
    {
        $purchase = $this->order();
        $item = $purchase->items->sole();

        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$item->id => 24], 'note' => 'SJ-1'])->assertSessionHasNoErrors();
        $this->assertSame(Purchase::STATUS_PARTIALLY_RECEIVED, $purchase->refresh()->status);
        $this->assertSame(34, $this->noodles->refresh()->stock);

        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$item->id => 25]])->assertSessionHasErrors('items');
        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$item->id => 0]])->assertSessionHasErrors('items');

        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('Diterima sebagian')->assertSee('GRN-')->assertSee('Tutup Sisa PO');
        $this->get(route('purchases.receipts.print', [$purchase, $purchase->receipts()->sole()]))->assertOk()->assertSee('1 Dus (24)')->assertSee('SJ-1');

        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$item->id => 24]])->assertSessionHasNoErrors();
        $this->assertSame(Purchase::STATUS_RECEIVED, $purchase->refresh()->status);
        // (10 × 2.000 + 48 × 2.500) / 58
        $this->assertSame([58, 2414], [$this->noodles->refresh()->stock, (int) $this->noodles->cost]);
    }

    public function test_closing_a_short_order_bills_only_what_came(): void
    {
        $purchase = $this->order();
        $this->pay($purchase, 100000);
        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$purchase->items->sole()->id => 24]])->assertSessionHasNoErrors();
        $this->post(route('purchases.cancel', $purchase))->assertSessionHasNoErrors();

        $purchase->refresh();
        $this->assertSame([Purchase::STATUS_RECEIVED, 60000, 40000, 0], [$purchase->status, $purchase->total, $purchase->overpaid(), $purchase->outstanding()]);
    }

    public function test_goods_can_be_sent_back_and_the_money_returned(): void
    {
        $purchase = $this->order(['receive_now' => 1]);
        $item = $purchase->items->sole();
        $this->pay($purchase, 120000);

        $this->post(route('purchases.returns.store', $purchase), ['qty' => [$item->id => 49], 'reason' => 'damaged'])->assertSessionHasErrors('items');
        $this->post(route('purchases.returns.store', $purchase), ['qty' => [$item->id => 24], 'reason' => 'damaged', 'note' => 'Basah'])->assertSessionHasNoErrors();

        $this->assertSame(34, $this->noodles->refresh()->stock);
        $this->assertDatabaseHas(StockAdjustment::class, ['reason' => 'supplier_return', 'qty_change' => -24]);
        $this->assertSame(60000, $purchase->refresh()->overpaid());

        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('Catat Uang Kembali')->assertSee('RTV-');
        $this->get(route('purchases.returns.print', [$purchase, $purchase->returns()->sole()]))->assertOk()->assertSee('Basah')->assertSee('Rusak / cacat');

        $this->post(route('purchases.refunds.store', $purchase), ['amount' => 60001, 'paid_at' => StoreClock::today()->toDateString(), 'payment_method' => 'cash'])
            ->assertSessionHasErrors('amount');
        $this->pay($purchase, 60000, 'purchases.refunds.store');
        $this->assertSame([0, 60000], [$purchase->refresh()->overpaid(), $purchase->paid_amount]);

        $flow = app(CashFlowReportService::class)->build(StoreClock::today(), StoreClock::today());
        $this->assertSame([60000, 60000, -60000], [$flow['summary']['supplier_paid'], $flow['summary']['cash_supplier_paid'], $flow['summary']['net_after_expenses']]);
        $this->get(route('reports.cash-flow'))->assertOk()->assertSee('Bayar supplier');
    }

    public function test_orders_can_be_edited_until_goods_arrive(): void
    {
        $purchase = $this->order();
        $today = StoreClock::today()->toDateString();
        $this->get(route('purchases.edit', $purchase))->assertOk()->assertSee('Ubah '.$purchase->code);

        $this->put(route('purchases.update', $purchase), [
            'supplier_id' => $this->supplier->id, 'ordered_at' => $today, 'due_date' => $today,
            'items' => [['product_id' => $this->noodles->id, 'qty' => 12, 'cost' => 2600]],
        ])->assertSessionHasNoErrors();
        $this->assertSame([31200, 12], [$purchase->refresh()->total, $purchase->items()->sole()->qty]);

        $this->post(route('purchases.receipts.store', $purchase), ['qty' => [$purchase->items()->sole()->id => 5]])->assertSessionHasNoErrors();
        $this->get(route('purchases.edit', $purchase))->assertOk()->assertSee('Sebagian barang sudah datang');
        $this->put(route('purchases.update', $purchase), [
            'note' => 'Sisa besok', 'items' => [['product_id' => $this->noodles->id, 'qty' => 1, 'cost' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame([31200, 'Sisa besok'], [$purchase->refresh()->total, $purchase->note]);

        $this->post(route('purchases.receipts.store', $purchase))->assertSessionHasNoErrors();
        $this->get(route('purchases.edit', $purchase))->assertRedirect(route('purchases.show', $purchase));
    }

    public function test_late_goods_are_refused_until_the_limit_moves(): void
    {
        $purchase = $this->order(['not_after' => StoreClock::today()->toDateString()]);
        $this->travel(2)->days();

        $this->post(route('purchases.receipts.store', $purchase))->assertSessionHasErrors('items');
        $this->get(route('purchases.show', $purchase))->assertOk()->assertSee('(lewat batas)')->assertDontSee('Terima Barang');
        $this->get(route('purchases.index'))->assertSee('Lewat batas terima');
        $this->assertSame(10, $this->noodles->refresh()->stock);
    }

    public function test_cancelled_orders_leave_the_down_payment_to_collect(): void
    {
        $purchase = $this->order();
        $this->pay($purchase, 50000);
        $this->post(route('purchases.cancel', $purchase))->assertSessionHasNoErrors();

        $this->assertSame([Purchase::STATUS_CANCELLED, 50000, 0], [$purchase->refresh()->status, $purchase->overpaid(), $purchase->outstanding()]);
        $this->post(route('purchases.receipts.store', $purchase))->assertSessionHasErrors('items');
    }

    public function test_the_form_suggests_what_runs_low(): void
    {
        $this->noodles->update(['stock' => 2]);

        $this->get(route('purchases.create'))->assertOk()
            ->assertSee('Isi dari stok menipis (1)')
            ->assertViewHas('suggestions', fn ($rows) => $rows->all() === [['product_id' => $this->noodles->id, 'qty' => 8, 'cost' => 2000]]);
    }

    public function test_orders_can_be_printed_and_sent_by_whatsapp(): void
    {
        $purchase = $this->order();

        $this->get(route('purchases.print', $purchase))->assertOk()->assertSee($purchase->code)->assertSee('2 Dus (48)')->assertSee('Rp 60.000');
        $this->get(route('purchases.show', $purchase))->assertSee('wa.me/6281234567890', false);
    }

    public function test_supplier_debt_counts_returned_goods(): void
    {
        $purchase = $this->order(['receive_now' => 1]);
        $this->post(route('purchases.returns.store', $purchase), ['qty' => [$purchase->items->sole()->id => 24], 'reason' => 'excess'])->assertSessionHasNoErrors();

        $this->get(route('suppliers.index'))->assertOk()->assertSee('Total hutang Rp 60.000')->assertViewHas('totalDebt', 60000);
    }

    public function test_cashiers_cannot_reach_purchasing(): void
    {
        $purchase = $this->order();
        $this->actingAs(User::factory()->create());

        $this->post(route('purchases.receipts.store', $purchase))->assertForbidden();
        $this->get(route('purchases.print', $purchase))->assertForbidden();
        $this->assertSame(0, Transaction::count());
    }
}
