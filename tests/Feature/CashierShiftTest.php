<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CashierShift;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CashierShiftTest extends TestCase
{
    use RefreshDatabase;

    private function coffee(): Product
    {
        return Product::create(['sku' => 'KOPI', 'name' => 'Kopi', 'price' => 10000, 'cost' => 5000, 'stock' => 50]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function sell(User $user, Product $product, int $qty, array $extra = []): void
    {
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => $qty]],
            'cash' => 100000,
            'payment_method' => 'cash',
            ...$extra,
        ])->assertOk();
    }

    private function open(User $user, int $cash = 0): CashierShift
    {
        $this->actingAs($user)->post(route('shifts.store'), ['opening_cash' => $cash])->assertSessionHasNoErrors();

        return CashierShift::latest('id')->firstOrFail();
    }

    public function test_shift_counts_only_its_own_cashier_and_time(): void
    {
        [$ani, $budi] = User::factory()->count(2)->create();
        $admin = User::factory()->admin()->create();
        $product = $this->coffee();

        $this->travelTo(Carbon::parse('2026-12-26 01:00:00'));
        $this->sell($ani, $product, 1);

        $this->travelTo(Carbon::parse('2026-12-26 02:00:00'));
        $shift = $this->open($ani, 100000);

        $this->travelTo(Carbon::parse('2026-12-26 03:00:00'));
        $this->sell($ani, $product, 3);
        $this->sell($budi, $product, 5);
        $this->sell($ani, $product, 2, ['payment_method' => 'qris', 'cash' => 0]);

        foreach (['in' => 50000, 'out' => 20000] as $direction => $amount) {
            $this->actingAs($ani)->post(route('shifts.movements.store', $shift), ['direction' => $direction, 'amount' => $amount, 'note' => 'Uang receh'])
                ->assertRedirect(route('shifts.show', $shift));
        }

        // Kasir menghitung tanpa melihat angka sistem; admin melihatnya.
        $this->get(route('shifts.show', $shift))->assertOk()->assertDontSee('160.000')->assertDontSee('160000');
        $this->actingAs($admin)->get(route('shifts.show', $shift))->assertOk()->assertSee('Rp 160.000');
        $this->actingAs($ani);

        $this->travelTo(Carbon::parse('2026-12-26 04:00:00'));
        $this->post(route('shifts.close', $shift), ['counted_cash' => 155000])->assertRedirect(route('shifts.show', $shift));

        $shift->refresh();
        $this->assertSame(30000, $shift->cash_sales);
        $this->assertSame([50000, 20000], [$shift->cash_in, $shift->cash_out]);
        $this->assertSame(160000, $shift->expected_cash);
        $this->assertSame(-5000, $shift->difference);
        $this->assertTrue(ActivityLog::where('action', 'shift.close')->exists());

        $this->actingAs($admin)->post(route('shifts.close', $shift), ['counted_cash' => 0])->assertSessionHasErrors('shift');
        $this->assertSame(155000, $shift->refresh()->counted_cash);
        $this->get(route('shifts.show', $shift))->assertOk()->assertSee('Kurang Rp 5.000');
    }

    public function test_shift_counts_cash_debt_payments_refunds_and_expenses(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $product = $this->coffee();

        $this->travelTo(Carbon::parse('2026-12-26 02:00:00'));
        $shift = $this->open($admin);

        $this->travelTo(Carbon::parse('2026-12-26 03:00:00'));
        $this->sell($admin, $product, 4, ['payment_method' => 'credit', 'cash' => 0, 'customer_id' => $customer->id]);
        $this->post(route('customers.debt-payments.store', $customer), ['amount' => 15000, 'method' => 'cash'])->assertSessionHasNoErrors();
        $this->sell($admin, $product, 2);

        $sale = Transaction::with('items')->where('payment_method', 'cash')->firstOrFail();
        $this->post(route('transactions.returns.store', $sale), ['reason' => 'Rusak', 'items' => [$sale->items[0]->id => 1]])->assertSessionHasNoErrors();

        foreach (['2026-12-26' => 3000, '2026-12-01' => 9000] as $date => $amount) {
            $this->post(route('expenses.store'), ['date' => $date, 'category' => 'listrik', 'description' => 'Token', 'amount' => $amount, 'payment_method' => 'cash'])
                ->assertSessionHasNoErrors();
        }

        $this->travelTo(Carbon::parse('2026-12-26 04:00:00'));
        $this->post(route('shifts.close', $shift), ['counted_cash' => 22000]);

        $shift->refresh();
        $this->assertSame([20000, 15000, 10000, 3000], [$shift->cash_sales, $shift->cash_debt_payments, $shift->cash_refunds, $shift->cash_expenses]);
        $this->assertSame(0, $shift->difference);
    }

    public function test_cashiers_only_reach_their_own_shifts(): void
    {
        [$ani, $budi] = User::factory()->count(2)->create();
        $admin = User::factory()->admin()->create();
        $shift = $this->open($ani, 10000);

        $this->post(route('shifts.store'), ['opening_cash' => 5000])->assertSessionHasErrors('opening_cash');

        $this->actingAs($budi)->get(route('shifts.show', $shift))->assertForbidden();
        $this->post(route('shifts.close', $shift), ['counted_cash' => 0])->assertForbidden();
        $this->post(route('shifts.movements.store', $shift), ['direction' => 'out', 'amount' => 1000, 'note' => 'x'])->assertForbidden();
        $this->get(route('shifts.index'))->assertOk()->assertDontSee($ani->name);

        $this->actingAs($admin)->get(route('shifts.show', $shift))->assertOk();
        $this->get(route('shifts.index'))->assertOk()->assertSee($ani->name);
    }

    public function test_selling_can_require_an_open_shift(): void
    {
        $ani = User::factory()->create();
        $product = $this->coffee();
        Setting::set('require_shift', '1');

        $this->actingAs($ani)->get(route('kasir'))->assertSee('Shift Anda belum dibuka');
        $this->postJson(route('kasir.store'), ['items' => [['product_id' => $product->id, 'qty' => 1]], 'cash' => 10000])
            ->assertJsonValidationErrors('shift');
        $this->assertSame(0, Transaction::count());

        $this->open($ani);
        $this->sell($ani, $product, 1);
        $this->get(route('kasir'))->assertDontSee('Shift Anda belum dibuka');
    }

    public function test_the_next_cashier_waits_until_the_previous_shift_is_closed(): void
    {
        [$ani, $budi] = User::factory()->count(2)->create();
        $shift = $this->open($ani);

        $this->actingAs($budi)->post(route('shifts.store'), ['opening_cash' => 0])->assertSessionHasErrors('opening_cash');
        $this->actingAs($ani)->post(route('shifts.close', $shift), ['counted_cash' => 0]);
        $this->open($budi);
        $this->assertSame(2, CashierShift::count());
    }

    public function test_a_shift_left_open_from_yesterday_locks_the_till(): void
    {
        $ani = User::factory()->create();
        $product = $this->coffee();
        $this->travelTo(Carbon::parse('2026-12-26 02:00:00'));
        $shift = $this->open($ani);
        $this->get(route('kasir'))->assertOk();

        $this->travelTo(Carbon::parse('2026-12-27 02:00:00'));
        $sale = ['items' => [['product_id' => $product->id, 'qty' => 1]], 'cash' => 10000];
        $this->get(route('kasir'))->assertRedirect(route('shifts.show', $shift));
        $this->postJson(route('kasir.store'), $sale)->assertJsonValidationErrors('shift');
        $this->postJson(route('kasir.store'), [...$sale, 'sold_at' => '2026-12-26T05:00:00Z'])->assertOk();

        $this->post(route('shifts.close', $shift), ['counted_cash' => 0]);
        $this->postJson(route('kasir.store'), $sale)->assertOk();
    }

    public function test_admins_close_their_shift_before_managing_the_shop(): void
    {
        $admin = User::factory()->admin()->create();
        $shift = $this->open($admin);

        foreach (['dashboard', 'settings.edit', 'products.create'] as $page) {
            $this->get(route($page))->assertRedirect(route('shifts.show', $shift));
        }

        $this->get(route('kasir'))->assertOk();
        $this->post(route('shifts.close', $shift), ['counted_cash' => 0]);
        $this->get(route('dashboard'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertRedirect(route('kasir'));
    }
}
