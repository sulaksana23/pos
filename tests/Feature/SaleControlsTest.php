<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleControlsTest extends TestCase
{
    use RefreshDatabase;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coffee = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10250, 'cost' => 4000, 'stock' => 5, 'is_active' => true]);
        $this->actingAs(User::factory()->create());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function sale(array $extra = []): array
    {
        return ['items' => [['product_id' => $this->coffee->id, 'qty' => 2]], 'payments' => [['method' => 'cash', 'amount' => 50000]], ...$extra];
    }

    public function test_cashiers_have_a_discount_limit_and_every_manual_discount_is_logged(): void
    {
        Setting::set('max_cashier_discount', '10');

        $this->postJson(route('kasir.store'), $this->sale(['discount' => 2051]))->assertStatus(422)
            ->assertJsonPath('message', 'Diskon manual kasir paling banyak 10% dari subtotal (Rp 2.050). Minta admin untuk diskon lebih besar.');
        $this->postJson(route('kasir.store'), $this->sale(['items' => [['product_id' => $this->coffee->id, 'qty' => 2, 'discount' => 1000]], 'discount' => 1051]))->assertStatus(422);
        $this->assertSame(0, Transaction::count());

        $this->postJson(route('kasir.store'), $this->sale(['discount' => 2050]))->assertOk();
        $this->assertSame(1, ActivityLog::where('action', 'transaction.discount')->count());

        $this->actingAs(User::factory()->admin()->create())->postJson(route('kasir.store'), $this->sale(['discount' => 20500]))->assertOk();
    }

    public function test_an_offline_sale_over_the_limit_is_saved_but_flagged_for_review(): void
    {
        Setting::set('max_cashier_discount', '10');

        $this->postJson(route('kasir.store'), $this->sale(['discount' => 10000, 'sold_at' => now()->subHour()->toISOString(), 'expected_total' => 10500]))->assertOk();

        $this->assertStringContainsString('diskon manual Rp 10.000 melewati batas 10%', ActivityLog::where('action', 'transaction.offline_review')->sole()->description);
    }

    public function test_only_cash_totals_are_rounded_down(): void
    {
        Setting::set('cash_rounding', '500');

        $this->postJson(route('kasir.store'), $this->sale(['items' => [['product_id' => $this->coffee->id, 'qty' => 1]]]))
            ->assertOk()->assertJsonPath('total', 10000)->assertJsonPath('adjustment', 250)->assertJsonPath('discount', 0);
        $sale = Transaction::sole();
        $this->assertSame([250, 250, 40000], [$sale->adjustment, $sale->discount, $sale->change]);
        $this->get(route('transactions.receipt', $sale))->assertSee('Pembulatan')->assertDontSee('Diskon');

        $this->postJson(route('kasir.store'), $this->sale(['items' => [['product_id' => $this->coffee->id, 'qty' => 1]], 'payments' => [['method' => 'qris', 'amount' => 10250]]]))
            ->assertOk()->assertJsonPath('total', 10250);
    }

    public function test_store_credit_stops_at_the_customer_limit(): void
    {
        $customer = Customer::factory()->create(['name' => 'Bu Sri', 'credit_limit' => 30000]);
        $credit = $this->sale(['customer_id' => $customer->id, 'payments' => [['method' => 'credit', 'amount' => 20500]]]);

        $this->postJson(route('kasir.store'), $credit)->assertOk();
        $this->postJson(route('kasir.store'), $credit)->assertStatus(422)
            ->assertJsonPath('message', 'Kasbon Bu Sri melewati batas Rp 30.000 (utang sekarang Rp 20.500).');
        $this->assertSame(20500, $customer->refresh()->debt);
    }

    public function test_only_admins_set_the_credit_limit(): void
    {
        $this->post(route('customers.store'), ['name' => 'Budi', 'credit_limit' => 999])->assertSessionHasNoErrors();
        $customer = Customer::sole();
        $this->assertNull($customer->credit_limit);

        $this->actingAs(User::factory()->admin()->create())->put(route('customers.update', $customer), ['name' => 'Budi', 'credit_limit' => 50000]);
        $this->assertSame(50000, $customer->refresh()->credit_limit);
    }

    public function test_other_branches_number_their_receipts_on_their_own(): void
    {
        $this->travelTo('2026-12-26 03:00:00');
        $branch = Branch::factory()->create();
        $this->postJson(route('kasir.store'), $this->sale())->assertOk()->assertJsonPath('receipt_no', 'TRX-20261226-0001');

        $this->actingAs(User::factory()->create(['branch_id' => $branch->id]));
        $this->app->make(StockService::class)->shift($branch->id, $this->coffee->id, 2);
        $this->postJson(route('kasir.store'), $this->sale())->assertOk()->assertJsonPath('receipt_no', "TRX-{$branch->id}-20261226-0001");
    }
}
