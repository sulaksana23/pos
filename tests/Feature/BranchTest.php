<?php

namespace Tests\Feature;

use App\Http\Middleware\UseBranch;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\CashClosing;
use App\Models\Concerns\BranchScope;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\OpenBill;
use App\Models\OpenBillItem;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Purchase;
use App\Models\Setting;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BranchTest extends TestCase
{
    use RefreshDatabase;

    private Branch $ubud;

    private User $admin;

    private User $ani;

    private User $budi;

    private Product $rice;

    /**
     * Ani di cabang pertama, Budi di Ubud. Beras: total 30, 10 di antaranya di Ubud.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->ubud = Branch::factory()->create(['name' => 'Ubud']);
        $this->admin = User::factory()->superadmin()->create();
        $this->ani = User::factory()->create();
        $this->budi = User::factory()->create(['branch_id' => $this->ubud->id]);
        $this->rice = Product::create(['sku' => 'BERAS', 'name' => 'Beras', 'price' => 10000, 'cost' => 6000, 'stock' => 30, 'stock_alert' => 3]);
        BranchStock::create(['branch_id' => $this->ubud->id, 'product_id' => $this->rice->id, 'qty' => 10]);
    }

    /**
     * @param  array{int, int, int}  $expected  total, cabang pertama, Ubud
     */
    private function assertStock(array $expected): void
    {
        $total = $this->rice->refresh()->stock;
        $ubud = (int) BranchStock::sum('qty');

        $this->assertSame($expected, [$total, $total - $ubud, $ubud]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function cart(int $qty, array $extra = []): array
    {
        return ['items' => [['product_id' => $this->rice->id, 'qty' => $qty]], 'cash' => 1000000, 'payment_method' => 'cash', ...$extra];
    }

    private function latestSale(): Transaction
    {
        return Transaction::withoutGlobalScope(BranchScope::class)->with('items')->latest('id')->firstOrFail();
    }

    private function adminInUbud(): self
    {
        return $this->actingAs($this->admin)->withSession([UseBranch::CHOSEN => $this->ubud->id]);
    }

    public function test_sales_only_use_the_cashiers_own_branch(): void
    {
        $this->actingAs($this->budi)->postJson(route('kasir.store'), $this->cart(11))->assertStatus(422);
        $this->postJson(route('kasir.store'), $this->cart(4))->assertOk();
        $this->assertStock([26, 20, 6]);
        $ubudSale = $this->latestSale();
        $this->assertSame($this->ubud->id, $ubudSale->branch_id);
        $this->assertSame(6, $this->get(route('kasir'))->viewData('products')[0]['stock']);

        $this->actingAs($this->ani)->postJson(route('kasir.store'), $this->cart(5))->assertOk();
        $this->assertStock([21, 15, 6]);
        $this->assertNotSame($ubudSale->receipt_no, $this->latestSale()->receipt_no);

        $this->actingAs($this->admin)->get(route('transactions.show', $ubudSale))->assertNotFound();
        $this->get(route('transactions.index'))->assertOk()->assertDontSee($ubudSale->receipt_no);
        $this->adminInUbud()->get(route('transactions.show', $ubudSale))->assertOk();
    }

    public function test_admins_switch_branches_and_act_on_that_branchs_stock(): void
    {
        $this->actingAs($this->budi)->postJson(route('kasir.store'), $this->cart(4))->assertOk();
        $sale = $this->latestSale();

        $this->actingAs($this->ani)->post(route('branches.switch', $this->ubud))->assertForbidden();
        $this->actingAs($this->admin)->post(route('branches.switch', $this->ubud))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas(UseBranch::CHOSEN, $this->ubud->id);

        $this->adminInUbud()->post(route('transactions.returns.store', $sale), ['reason' => 'Rusak', 'items' => [$sale->items[0]->id => 1]])->assertSessionHasNoErrors();
        $this->assertStock([27, 20, 7]);

        $this->post(route('stock-adjustments.store'), ['product_id' => $this->rice->id, 'mode' => 'set', 'qty' => 12, 'reason' => 'stock_opname'])->assertSessionHasNoErrors();
        $this->assertStock([32, 20, 12]);
        $this->assertDatabaseHas('stock_adjustments', ['branch_id' => $this->ubud->id, 'qty_before' => 7, 'qty_after' => 12]);

        $this->put(route('products.update', $this->rice), ['sku' => 'BERAS', 'name' => 'Beras', 'price' => 10000, 'cost' => 6000, 'stock' => 9, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertStock([29, 20, 9]);

        $this->post(route('transactions.void', $this->latestSale()), ['reason' => 'x']);
        $this->post(route('products.store'), ['sku' => 'GULA', 'name' => 'Gula', 'price' => 1000, 'cost' => 500, 'stock' => 5, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(5, (int) BranchStock::where('product_id', Product::where('sku', 'GULA')->value('id'))->value('qty'));
    }

    public function test_receiving_goods_averages_the_cost_over_every_branch(): void
    {
        $this->adminInUbud()->post(route('purchases.store'), [
            'supplier_id' => Supplier::factory()->create()->id,
            'ordered_at' => now()->toDateString(),
            'receive_now' => 1,
            'items' => [['product_id' => $this->rice->id, 'qty' => 10, 'cost' => 10000]],
        ])->assertSessionHasNoErrors();

        $this->assertStock([40, 20, 20]);
        $this->assertSame(7000, $this->rice->cost);
        $this->assertSame($this->ubud->id, Purchase::withoutGlobalScopes()->firstOrFail()->branch_id);
    }

    public function test_transfers_move_stock_and_expiry_dates(): void
    {
        ProductBatch::create(['product_id' => $this->rice->id, 'expires_at' => '2027-01-10', 'qty' => 4]);
        ProductBatch::create(['product_id' => $this->rice->id, 'expires_at' => '2027-03-10', 'qty' => 6]);
        $send = fn (int $qty, ?int $to = null) => ['to_branch_id' => $to ?? $this->ubud->id, 'items' => [['product_id' => $this->rice->id, 'qty' => $qty]]];

        $this->actingAs($this->ani)->post(route('stock-transfers.store'), $send(1))->assertForbidden();
        $this->actingAs($this->admin)->post(route('stock-transfers.store'), $send(21))->assertSessionHasErrors('items');
        $this->post(route('stock-transfers.store'), $send(1, Branch::MAIN))->assertSessionHasErrors('to_branch_id');
        $this->assertStock([30, 20, 10]);

        $this->post(route('stock-transfers.store'), $send(15))->assertRedirect(route('stock-transfers.index'));
        $this->assertStock([15, 5, 10]);
        $transfer = StockTransfer::with('items')->firstOrFail();
        $received = fn (int $qty) => ['received' => [$transfer->items[0]->id => $qty]];

        $this->actingAs($this->ani)->post(route('stock-transfers.receive', $transfer), $received(15))->assertNotFound();
        $this->actingAs($this->budi)->get(route('kasir'))->assertSee('1 kiriman stok menunggu diterima');
        $this->get(route('stock-transfers.index'))->assertOk()->assertSee('Terima kiriman')->assertDontSee('Cabang tujuan');
        $this->post(route('stock-transfers.receive', $transfer), $received(16))->assertSessionHasErrors('received');
        $this->post(route('stock-transfers.receive', $transfer), $received(13))->assertRedirect(route('stock-transfers.index'));
        $this->assertStock([28, 5, 23]);
        $this->post(route('stock-transfers.receive', $transfer), $received(13))->assertSessionHasErrors('transfer');
        $this->assertStock([28, 5, 23]);
        $this->actingAs($this->admin);
        $this->get(route('stock-transfers.index'))->assertOk()->assertSee('Ke Ubud')->assertSee('Beras (13 dari 15, kurang 2)');

        $this->assertSame([
            [Branch::MAIN, '2027-03-10', 5],
            [$this->ubud->id, '2027-01-10', 4],
            [$this->ubud->id, '2027-03-10', 1],
        ], ProductBatch::withoutGlobalScopes()->orderBy('branch_id')->orderBy('expires_at')->get()
            ->map(fn (ProductBatch $batch) => [$batch->branch_id, $batch->expires_at->toDateString(), $batch->qty])->all());
        $this->assertSame(-2, (int) StockAdjustment::withoutGlobalScopes()->sum('qty_change'));
    }

    public function test_cancelled_transfers_come_back_with_their_dates(): void
    {
        ProductBatch::create(['product_id' => $this->rice->id, 'expires_at' => '2027-01-10', 'qty' => 20]);
        $this->actingAs($this->admin)->post(route('stock-transfers.store'), ['to_branch_id' => $this->ubud->id, 'items' => [['product_id' => $this->rice->id, 'qty' => 8]]]);
        $cancel = route('stock-transfers.cancel', StockTransfer::firstOrFail());

        $this->budi->update(['branch_id' => Branch::MAIN]);
        $this->put(route('branches.update', $this->ubud), ['name' => 'Ubud', 'is_active' => 0])->assertSessionHasErrors('is_active');

        $this->actingAs($this->ani)->post($cancel)->assertForbidden();
        $this->actingAs($this->admin)->post($cancel)->assertRedirect(route('stock-transfers.index'));
        $this->assertStock([30, 20, 10]);
        $this->assertSame(20, (int) ProductBatch::sum('qty'));
        $this->post($cancel)->assertSessionHasErrors('transfer');
        $this->assertStock([30, 20, 10]);
    }

    public function test_goods_on_the_way_still_count_in_the_average_cost(): void
    {
        $this->actingAs($this->admin)->post(route('stock-transfers.store'), ['to_branch_id' => $this->ubud->id, 'items' => [['product_id' => $this->rice->id, 'qty' => 20]]]);
        $this->post(route('purchases.store'), [
            'supplier_id' => Supplier::factory()->create()->id,
            'ordered_at' => now()->toDateString(),
            'receive_now' => 1,
            'items' => [['product_id' => $this->rice->id, 'qty' => 10, 'cost' => 10000]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(7000, $this->rice->refresh()->cost);
    }

    public function test_a_branch_can_sell_at_its_own_price(): void
    {
        $save = fn (mixed $price) => $this->actingAs($this->admin)->put(route('products.update', $this->rice), [
            'sku' => 'BERAS', 'name' => 'Beras', 'price' => 10000, 'cost' => 6000, 'stock' => 20, 'is_active' => 1,
            'wholesale_min_qty' => 3, 'wholesale_price' => 9000,
            'branch_prices' => [$this->ubud->id => $price, Branch::MAIN => ''],
        ]);

        $save(-1)->assertSessionHasErrors("branch_prices.{$this->ubud->id}");
        $save(12000)->assertRedirect(route('products.index'));
        $this->get(route('products.edit', $this->rice))->assertOk()->assertSee('Harga per cabang')->assertSee('value="12000"', false);
        $this->assertSame(10000, $this->adminInUbud()->get(route('products.edit', $this->rice))->viewData('product')->price);
        $this->flushSession();

        $this->assertSame(10000, $this->actingAs($this->ani)->get(route('kasir'))->viewData('products')[0]['price']);
        $this->assertSame(12000, $this->actingAs($this->budi)->get(route('kasir'))->viewData('products')[0]['price']);
        $this->postJson(route('kasir.open-bills.store'), ['order_type' => 'takeaway', 'items' => [['product_id' => $this->rice->id, 'qty' => 1]]])->assertSuccessful();
        $this->assertSame(12000, (int) OpenBillItem::firstOrFail()->price);

        foreach ([1 => 12000, 3 => 27000] as $qty => $total) {
            $this->postJson(route('kasir.store'), $this->cart($qty))->assertOk();
            $this->assertSame($total, (int) $this->latestSale()->total);
        }

        $save(8000);
        $this->actingAs($this->budi)->postJson(route('kasir.store'), $this->cart(3))->assertOk();
        $this->assertSame(24000, (int) $this->latestSale()->total);

        $save('');
        $this->assertDatabaseCount('branch_prices', 0);
    }

    public function test_each_branch_follows_its_own_clock(): void
    {
        Setting::set('timezone', 'Asia/Makassar');
        $this->ubud->update(['timezone' => 'Asia/Jakarta']);
        $this->travelTo(Carbon::parse('2026-12-26 16:30:00'));

        $this->actingAs($this->budi)->postJson(route('kasir.store'), $this->cart(1))->assertOk();
        $this->assertStringStartsWith("TRX-{$this->ubud->id}-20261226-", $this->latestSale()->receipt_no);

        $this->actingAs($this->ani)->postJson(route('kasir.store'), $this->cart(1))->assertOk();
        $this->assertStringStartsWith('TRX-20261227-', $this->latestSale()->receipt_no);
    }

    public function test_cash_closings_reports_and_low_stock_stay_apart(): void
    {
        $customer = Customer::factory()->create();
        $this->actingAs($this->ani)->postJson(route('kasir.store'), $this->cart(2, ['customer_id' => $customer->id]))->assertOk();
        $this->actingAs($this->budi)->postJson(route('kasir.store'), $this->cart(8, ['customer_id' => $customer->id]))->assertOk();
        $form = ['date' => now()->toDateString(), 'opening_cash' => 0, 'counted_cash' => 0];

        $this->actingAs($this->admin)->post(route('cash-closings.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('cash-closings.store'), $form)->assertSessionHasErrors('date');
        $report = $this->get(route('reports.index'))->assertOk()->assertSee('Semua cabang');
        $this->assertSame(20000, $report->viewData('summary')['revenue']);
        $this->assertSame([20000, 80000], array_column($report->viewData('byBranch'), 'revenue'));
        $this->assertSame(20000, (int) $report->viewData('byPaymentMethod')->sum('total'));
        $this->assertSame(20000, $this->get(route('reports.cash-flow'))->viewData('summary')['cash_in']);
        $this->assertCount(0, $this->get(route('dashboard'))->viewData('lowStockProducts'));
        $this->assertSame(100000, (int) $this->get(route('customers.index'))->viewData('customers')[0]->transactions_sum_total);

        $this->adminInUbud()->post(route('cash-closings.store'), $form)->assertSessionHasNoErrors();
        $this->assertCount(1, $this->get(route('dashboard'))->viewData('lowStockProducts'));
        $this->assertSame([20000, 80000], CashClosing::withoutGlobalScopes()->orderBy('branch_id')->pluck('cash_sales')->all());
    }

    public function test_tables_with_the_same_number_stay_apart(): void
    {
        $near = DiningTable::create(['number' => '1']);
        $this->adminInUbud()->post(route('tables.store'), ['number' => '1', 'is_active' => 1])->assertSessionHasNoErrors();
        $far = DiningTable::withoutGlobalScopes()->where('branch_id', $this->ubud->id)->firstOrFail();
        $order = fn (int $qty) => ['items' => [['product_id' => $this->rice->id, 'qty' => $qty]]];

        $this->postJson(route('self-order.store', $far->public_token), $order(11))->assertStatus(422);
        $this->postJson(route('self-order.store', $far->public_token), $order(2))->assertSuccessful();
        $this->assertSame($this->ubud->id, OpenBill::withoutGlobalScopes()->firstOrFail()->branch_id);
        $this->getJson(route('self-order.status', $near->public_token))->assertJsonPath('open_bill', null);

        $this->actingAs($this->budi)->get(route('kasir'))->assertViewHas('openBills', fn ($bills) => count($bills) === 1);
        $this->flushSession();
        $this->actingAs($this->ani)->get(route('kasir'))->assertViewHas('openBills', fn ($bills) => count($bills) === 0);
    }

    public function test_branches_with_staff_stay_active(): void
    {
        $this->actingAs($this->ani)->get(route('branches.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('branches.index', ['edit' => $this->ubud->id]))->assertOk()->assertSee('Ubah Ubud');
        $form = ['name' => 'Ubud', 'is_active' => 0];

        $this->put(route('branches.update', $this->ubud), $form)->assertSessionHasErrors('is_active');
        $this->put(route('branches.update', Branch::MAIN), ['name' => 'Pusat', 'is_active' => 0])->assertSessionHasErrors('is_active');

        $this->put(route('users.update', $this->budi), ['name' => 'Budi', 'email' => $this->budi->email, 'role' => 'kasir', 'active' => 1, 'branch_id' => Branch::MAIN])->assertSessionHasNoErrors();
        $this->put(route('branches.update', $this->ubud), $form)->assertSessionHasNoErrors();
        $this->assertFalse($this->ubud->refresh()->is_active);
        $this->assertSame(Branch::MAIN, $this->budi->refresh()->branch_id);
    }
}
