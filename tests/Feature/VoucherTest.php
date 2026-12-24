<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class VoucherTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->product = Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 50000,
            'cost' => 10000,
            'stock' => 50,
            'stock_alert' => 2,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sell(array $extra = [], int $qty = 1): TestResponse
    {
        return $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), array_merge([
            'items' => [['product_id' => $this->product->id, 'qty' => $qty]],
            'cash' => 1000000,
        ], $extra));
    }

    public function test_nominal_voucher_reduces_total_and_counts_usage(): void
    {
        $voucher = Voucher::factory()->create(['code' => 'HEMAT10', 'value' => 10000]);

        $this->sell(['voucher_code' => 'hemat10'])
            ->assertOk()
            ->assertJsonPath('total', 40000)
            ->assertJsonPath('voucher_discount', 10000)
            ->assertJsonPath('voucher_code', 'HEMAT10');

        $this->assertSame(1, $voucher->fresh()->used_count);
        $this->assertSame($voucher->id, Transaction::sole()->voucher_id);
    }

    public function test_percent_voucher_respects_max_discount_and_is_applied_before_tax(): void
    {
        Voucher::factory()->percent(20, 15000)->create(['code' => 'PERSEN20']);

        $this->sell(['voucher_code' => 'PERSEN20', 'tax_rate' => 10], 2)
            ->assertOk()
            ->assertJsonPath('voucher_discount', 15000)
            ->assertJsonPath('tax', 8500)
            ->assertJsonPath('total', 93500);
    }

    public function test_voucher_rules_are_enforced(): void
    {
        Voucher::factory()->create(['code' => 'MIN100', 'min_spend' => 100000]);
        Voucher::factory()->create(['code' => 'EXPIRED', 'ends_at' => today()->subDay()]);
        Voucher::factory()->create(['code' => 'SOON', 'starts_at' => today()->addDay()]);
        Voucher::factory()->create(['code' => 'HABIS', 'usage_limit' => 1, 'used_count' => 1]);
        Voucher::factory()->create(['code' => 'OFF', 'is_active' => false]);

        foreach (['MIN100', 'EXPIRED', 'SOON', 'HABIS', 'OFF', 'TIDAKADA'] as $code) {
            $this->sell(['voucher_code' => $code])->assertStatus(422);
        }

        $this->assertSame(0, Transaction::count());
    }

    public function test_voucher_and_points_combine(): void
    {
        Setting::set('loyalty_point_value', '1000');
        Voucher::factory()->create(['code' => 'HEMAT10', 'value' => 10000]);
        $customer = Customer::factory()->create(['points' => 100]);

        $this->sell(['voucher_code' => 'HEMAT10', 'customer_id' => $customer->id, 'redeem_points' => 40])
            ->assertOk()
            ->assertJsonPath('discount', 50000)
            ->assertJsonPath('total', 0);

        $this->sell(['voucher_code' => 'HEMAT10', 'customer_id' => $customer->id, 'redeem_points' => 41])
            ->assertStatus(422);
    }

    public function test_void_returns_voucher_quota(): void
    {
        $voucher = Voucher::factory()->create(['code' => 'SEKALI', 'usage_limit' => 1]);
        $this->sell(['voucher_code' => 'SEKALI'])->assertOk();

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('transactions.void', Transaction::sole()), ['reason' => 'Batal']);

        $this->assertSame(0, $voucher->fresh()->used_count);
    }

    public function test_check_endpoint_returns_discount_or_reason(): void
    {
        Voucher::factory()->create(['code' => 'HEMAT10', 'value' => 10000, 'min_spend' => 30000]);
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->getJson(route('vouchers.check', ['code' => 'hemat10', 'spend' => 50000]))
            ->assertOk()
            ->assertJsonPath('discount', 10000);

        $this->actingAs($kasir)->getJson(route('vouchers.check', ['code' => 'HEMAT10', 'spend' => 20000]))
            ->assertStatus(422);
    }

    public function test_admin_manages_vouchers_and_kasir_cannot(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('vouchers.store'), [
            'code' => 'akhir-tahun',
            'name' => 'Akhir Tahun',
            'type' => 'percent',
            'value' => 15,
            'max_discount' => 20000,
            'is_active' => 1,
        ])->assertRedirect(route('vouchers.index'));

        $this->assertDatabaseHas('vouchers', ['code' => 'AKHIR-TAHUN', 'type' => 'percent', 'max_discount' => 20000]);

        $this->actingAs($admin)->post(route('vouchers.store'), [
            'code' => 'BAD',
            'name' => 'Persen salah',
            'type' => 'percent',
            'value' => 150,
        ])->assertSessionHasErrors('value');

        $this->actingAs($admin)->get(route('vouchers.index'))->assertOk()->assertSee('AKHIR-TAHUN');
        $this->actingAs(User::factory()->create())->get(route('vouchers.index'))->assertForbidden();
    }
}
