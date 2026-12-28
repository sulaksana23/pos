<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jenis usaha per cabang, peran superadmin, komisi, layar pelanggan, dan dashboard.
 */
class BusinessTypeTest extends TestCase
{
    use RefreshDatabase;

    public function test_retail_shops_have_no_tables_or_kitchen(): void
    {
        $product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 0, 'stock' => 10, 'is_active' => true]);
        $admin = User::factory()->superadmin()->create();
        $this->actingAs($admin);
        $this->get(route('kitchen.index'))->assertOk();

        $this->put(route('branches.update', Branch::MAIN), ['name' => 'Toko', 'business_type' => 'retail'])->assertSessionHasNoErrors();
        $this->get(route('branches.index'))->assertOk()->assertSee(Branch::BUSINESS_TYPES['retail']);

        foreach (['kitchen.index', 'reservations.index', 'tables.index'] as $route) {
            $this->get(route($route))->assertNotFound();
        }

        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('kitchen.index'), false)->assertDontSee(route('tables.index'), false);
        $this->get(route('kasir'))->assertOk()->assertViewHas('servesTables', false);
        $this->postJson(route('kasir.store'), ['items' => [['product_id' => $product->id, 'qty' => 1]], 'cash' => 10000, 'order_type' => 'dine_in', 'table_number' => '3'])->assertOk();
        $this->assertSame(['takeaway', null, 0], [Transaction::sole()->order_type, Transaction::sole()->table_number, KitchenTicket::count()]);
    }

    public function test_admins_stay_in_their_branch_and_below_superadmins(): void
    {
        $ubud = Branch::factory()->create();
        $owner = User::factory()->superadmin()->create();
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('branches.index'))->assertForbidden();
        $this->post(route('branches.switch', $ubud))->assertForbidden();
        $this->get(route('users.edit', $owner))->assertForbidden();
        $this->delete(route('users.destroy', $owner))->assertForbidden();
        $this->get(route('users.create'))->assertOk()->assertDontSee('value="superadmin"', false);
        $this->get(route('users.index'))->assertOk()->assertDontSee(route('users.edit', $owner), false)->assertSee('Superadmin');

        $this->post(route('users.store'), [
            'name' => 'Naik', 'email' => 'naik@example.com', 'role' => 'superadmin', 'password' => 'password123', 'password_confirmation' => 'password123', 'active' => 1,
        ])->assertSessionHasErrors('role');
    }

    public function test_reports_show_commission_and_target(): void
    {
        $product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 100000, 'cost' => 0, 'stock' => 10, 'is_active' => true]);
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Ani', 'email' => 'ani@example.com', 'role' => 'kasir', 'password' => 'password123', 'password_confirmation' => 'password123',
            'active' => 1, 'commission_percent' => '2.5', 'monthly_target' => 3000000,
        ])->assertSessionHasNoErrors();

        $ani = User::firstWhere('email', 'ani@example.com');
        $this->assertSame([250, 3000000], [(int) $ani->commission_bps, (int) $ani->monthly_target]);
        $this->actingAs($ani)->postJson(route('kasir.store'), ['items' => [['product_id' => $product->id, 'qty' => 1]], 'cash' => 100000])->assertOk();

        // Laporan 30 hari: target penuh sebulan, komisi 2,5% dari omzet.
        $this->actingAs($admin)->get(route('reports.index', ['from' => now()->subDays(29)->toDateString(), 'to' => now()->toDateString()]))
            ->assertOk()->assertSee('Rp 2.500')->assertSee('3,3% dari Rp 3.000.000');
    }

    public function test_the_dashboard_covers_the_chosen_period(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('dashboard'))->assertOk()->assertViewHas('weekly', fn ($days) => $days->count() === 7);
        $this->get(route('dashboard', ['days' => 30]))->assertOk()->assertSee('Penjualan 30 hari terakhir')->assertViewHas('weekly', fn ($days) => $days->count() === 30);
        $this->get(route('dashboard', ['days' => 9999]))->assertOk()->assertViewHas('days', 7);
    }

    public function test_the_customer_display_needs_a_login(): void
    {
        $this->get(route('customer-display'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('customer-display'))->assertOk()->assertSee('Layar Pelanggan');
    }
}
