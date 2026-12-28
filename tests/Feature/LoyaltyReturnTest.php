<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoyaltyReturnTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('loyalty_earn_per', '10000');
        Setting::set('loyalty_point_value', '1000');
        $this->product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 50000, 'cost' => 10000, 'stock' => 50, 'stock_alert' => 2, 'is_active' => true]);
        $this->customer = Customer::factory()->create(['points' => 10]);
        $this->actingAs(User::factory()->admin()->create());
    }

    private function sell(int $qty, int $redeem = 0): Transaction
    {
        $this->postJson(route('kasir.store'), [
            'items' => [['product_id' => $this->product->id, 'qty' => $qty]],
            'cash' => 1000000,
            'customer_id' => $this->customer->id,
            'redeem_points' => $redeem,
        ])->assertOk();

        return Transaction::query()->latest('id')->firstOrFail();
    }

    private function giveBack(Transaction $sale, int $qty): void
    {
        $this->post(route('transactions.returns.store', $sale), [
            'reason' => 'Rusak',
            'items' => [$sale->items()->firstOrFail()->id => $qty],
        ])->assertSessionHas('success');
    }

    public function test_partial_returns_take_earned_points_and_give_back_redeemed_points(): void
    {
        // 150.000 - 10 poin (10.000) = 140.000 -> 14 poin.
        $sale = $this->sell(3, 10);
        $this->assertSame(14, $this->customer->fresh()->points);

        $this->giveBack($sale, 1);
        $this->assertSame(14 - 4 + 3, $this->customer->fresh()->points);

        // Retur terakhir menghabiskan sisanya: kembali ke saldo sebelum belanja.
        $this->giveBack($sale, 2);
        $this->assertSame(10, $this->customer->fresh()->points);
        $this->assertSame(14, (int) $sale->returns()->sum('points_deducted'));
        $this->assertSame(10, (int) $sale->returns()->sum('points_restored'));
    }

    public function test_spent_points_stop_at_zero(): void
    {
        $sale = $this->sell(2);
        $this->customer->update(['points' => 3]);

        $this->giveBack($sale, 2);

        $this->assertSame(0, $this->customer->fresh()->points);
        $this->assertSame(3, (int) $sale->returns()->sum('points_deducted'));
    }

    public function test_exchange_charges_the_chosen_option_and_keeps_the_member(): void
    {
        $sale = $this->sell(1);
        $size = ModifierGroup::factory()->required()->withOptions([['Regular', 0], ['Large', 5000]])->create();
        $this->product->modifierGroups()->attach($size);
        $payload = [
            'reason' => 'Tukar ukuran',
            'items' => [$sale->items()->firstOrFail()->id => 1],
            'replacement' => [['product_id' => $this->product->id, 'qty' => 1]],
            'payment_method' => 'transfer',
        ];

        $this->post(route('transactions.exchange', $sale), $payload)->assertSessionHasErrors('exchange');
        $this->assertSame(1, Transaction::count());

        $payload['replacement'][0]['modifier_ids'] = [Modifier::where('name', 'Large')->sole()->id];
        $this->post(route('transactions.exchange', $sale), $payload)->assertSessionHasNoErrors();

        $new = Transaction::query()->latest('id')->firstOrFail();
        $this->assertSame(55000, $new->total);
        $this->assertSame($this->customer->id, $new->customer_id);
        $this->assertSame('Large', $new->items()->firstOrFail()->modifiers[0]['name']);
        $this->assertSame(15, $this->customer->fresh()->points);
        $this->get(route('transactions.show', $new))->assertOk()->assertSee('Large');
    }

    public function test_open_bills_remember_the_member_through_split_and_merge(): void
    {
        $bill = $this->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'takeaway',
            'customer_id' => $this->customer->id,
            'items' => [['product_id' => $this->product->id, 'qty' => 2]],
        ])->assertOk()->assertJsonPath('open_bill.customer.points', 10)->json('open_bill');

        $split = $this->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [['open_bill_item_id' => $bill['items'][0]['id'], 'qty' => 1]],
        ])->assertOk()->json('split_bill');
        $this->assertSame($this->customer->id, $split['customer']['id']);

        $plain = $this->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $this->product->id, 'qty' => 1]],
        ])->assertOk()->assertJsonPath('open_bill.customer', null)->json('open_bill');
        $this->postJson(route('kasir.open-bills.merge', $plain['id']), ['source_bill_id' => $split['id']])
            ->assertOk()
            ->assertJsonPath('open_bill.customer.id', $this->customer->id);

        $this->customer->delete();
        $this->assertNull(OpenBill::findOrFail($plain['id'])->customer_id);
    }
}
