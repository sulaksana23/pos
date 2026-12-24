<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(int $price = 50000): Product
    {
        return Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => $price,
            'cost' => 10000,
            'stock' => 50,
            'stock_alert' => 2,
            'is_active' => true,
        ]);
    }

    private function enableLoyalty(int $earnPer = 10000, int $pointValue = 1000): void
    {
        Setting::set('loyalty_earn_per', (string) $earnPer);
        Setting::set('loyalty_point_value', (string) $pointValue);
    }

    public function test_kasir_can_quick_add_and_search_customers(): void
    {
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->postJson(route('customers.store'), ['name' => 'Siti', 'phone' => '0812-3456-7890'])
            ->assertCreated()
            ->assertJsonPath('customer.phone', '081234567890');

        $this->actingAs($kasir)->postJson(route('customers.store'), ['name' => 'Siti Lain', 'phone' => '081234567890'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->actingAs($kasir)->getJson(route('customers.search', ['q' => '0812']))
            ->assertOk()
            ->assertJsonCount(1, 'customers')
            ->assertJsonPath('customers.0.name', 'Siti');
    }

    public function test_sale_earns_points_on_net_spend_before_tax(): void
    {
        $this->enableLoyalty(10000);
        $customer = Customer::factory()->create();
        $product = $this->makeProduct(50000);

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'discount' => 5000,
            'tax_rate' => 10,
            'cash' => 100000,
            'customer_id' => $customer->id,
        ])
            ->assertOk()
            ->assertJsonPath('points_earned', 4)
            ->assertJsonPath('customer.points', 4);

        $transaction = Transaction::sole();
        $this->assertSame($customer->id, $transaction->customer_id);
        $this->assertSame($customer->name, $transaction->customer_name);
        $this->assertSame(4, $customer->fresh()->points);
    }

    public function test_redeeming_points_discounts_the_total(): void
    {
        $this->enableLoyalty(10000, 1000);
        $customer = Customer::factory()->create(['points' => 20]);
        $product = $this->makeProduct(50000);

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'customer_id' => $customer->id,
            'redeem_points' => 15,
        ])
            ->assertOk()
            ->assertJsonPath('total', 35000)
            ->assertJsonPath('points_discount', 15000)
            ->assertJsonPath('discount', 15000)
            ->assertJsonPath('points_earned', 3);

        $this->assertSame(20 - 15 + 3, $customer->fresh()->points);
    }

    public function test_cannot_redeem_more_points_than_balance_or_without_customer(): void
    {
        $this->enableLoyalty();
        $customer = Customer::factory()->create(['points' => 5]);
        $product = $this->makeProduct();
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'customer_id' => $customer->id,
            'redeem_points' => 6,
        ])->assertStatus(422);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'redeem_points' => 1,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(5, $customer->fresh()->points);
    }

    public function test_redeem_is_rejected_when_point_value_is_disabled(): void
    {
        $this->enableLoyalty(10000, 0);
        $customer = Customer::factory()->create(['points' => 10]);

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $this->makeProduct()->id, 'qty' => 1]],
            'cash' => 50000,
            'customer_id' => $customer->id,
            'redeem_points' => 5,
        ])->assertStatus(422);
    }

    public function test_void_reverses_points(): void
    {
        $this->enableLoyalty(10000, 1000);
        $customer = Customer::factory()->create(['points' => 10]);
        $product = $this->makeProduct(50000);

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'customer_id' => $customer->id,
            'redeem_points' => 10,
        ])->assertOk();

        $this->assertSame(4, $customer->fresh()->points);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('transactions.void', Transaction::sole()), ['reason' => 'Batal']);

        $this->assertSame(10, $customer->fresh()->points);
    }

    public function test_customer_detail_shows_history_and_only_admin_can_edit(): void
    {
        $customer = Customer::factory()->create(['name' => 'Budi Member']);
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('customers.index'))->assertOk()->assertSee('Budi Member');
        $this->actingAs($kasir)->get(route('customers.show', $customer))->assertOk()->assertSee('Riwayat Transaksi');
        $this->actingAs($kasir)->get(route('customers.edit', $customer))->assertForbidden();
        $this->actingAs($kasir)->delete(route('customers.destroy', $customer))->assertForbidden();

        $this->actingAs(User::factory()->admin()->create())->put(route('customers.update', $customer), [
            'name' => 'Budi Santoso',
            'phone' => '0899',
        ])->assertRedirect(route('customers.show', $customer));

        $this->assertSame('Budi Santoso', $customer->fresh()->name);
    }

    public function test_deleting_customer_keeps_transactions(): void
    {
        $customer = Customer::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 50000,
            'customer_id' => $customer->id,
        ])->assertOk();

        $this->actingAs(User::factory()->admin()->create())->delete(route('customers.destroy', $customer));

        $this->assertModelMissing($customer);
        $this->assertNull(Transaction::sole()->customer_id);
    }
}
