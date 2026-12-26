<?php

namespace Tests\Feature;

use App\Models\CashClosing;
use App\Models\Customer;
use App\Models\DebtPayment;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DebtTest extends TestCase
{
    use RefreshDatabase;

    private function rice(): Product
    {
        return Product::create(['sku' => 'BRS-5', 'name' => 'Beras 5 kg', 'price' => 50000, 'cost' => 40000, 'stock' => 20]);
    }

    private function buyOnCredit(User $user, Customer $customer, Product $product, int $qty = 1): Transaction
    {
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => $qty]],
            'payments' => [['method' => 'credit', 'amount' => $product->price * $qty]],
            'customer_id' => $customer->id,
        ])->assertOk()->assertJsonPath('payment_method_label', 'Kasbon');

        return Transaction::latest('id')->firstOrFail();
    }

    public function test_credit_sale_needs_customer_and_adds_to_their_debt(): void
    {
        $kasir = User::factory()->create();
        $customer = Customer::factory()->create();
        $sale = [
            'items' => [['product_id' => $this->rice()->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20000], ['method' => 'credit', 'amount' => 30000]],
        ];

        $this->actingAs($kasir)->postJson(route('kasir.store'), $sale)->assertStatus(422);
        $this->assertSame(0, Transaction::count());

        $this->actingAs($kasir)->postJson(route('kasir.store'), [...$sale, 'customer_id' => $customer->id])
            ->assertOk()
            ->assertJsonPath('customer.debt', 30000);
        $this->assertSame(30000, $customer->fresh()->debt);
    }

    public function test_cashier_can_record_payments_up_to_remaining_debt(): void
    {
        $kasir = User::factory()->create();
        $customer = Customer::factory()->create();
        $this->buyOnCredit($kasir, $customer, $this->rice());
        $url = route('customers.debt-payments.store', $customer);

        $this->actingAs($kasir)->post($url, ['amount' => 50001, 'method' => 'cash'])->assertSessionHasErrors('amount');
        $this->actingAs($kasir)->post($url, ['amount' => 10000, 'method' => 'credit'])->assertSessionHasErrors('method');
        $this->actingAs($kasir)->post($url, ['amount' => 20000, 'method' => 'cash', 'note' => 'Titip'])
            ->assertRedirect(route('customers.show', $customer));

        $payment = DebtPayment::sole();
        $this->assertSame([20000, 30000], [$payment->amount, $payment->debt_after]);

        $this->actingAs($kasir)->get(route('debts.index'))->assertOk()
            ->assertViewHas('totalDebt', 30000)
            ->assertSee($customer->name)
            ->assertSee('Rp 20.000');
        $this->actingAs($kasir)->get(route('customers.show', $customer))->assertOk()->assertSee('Titip');

        auth()->logout();
        $this->get(route('debts.index'))->assertRedirect(route('login'));
    }

    public function test_return_reduces_debt_before_money_is_paid_back(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $sale = $this->buyOnCredit($admin, $customer, $this->rice(), 2);

        $this->actingAs($admin)->post(route('customers.debt-payments.store', $customer), ['amount' => 70000, 'method' => 'transfer']);
        $this->actingAs($admin)->post(route('transactions.returns.store', $sale), [
            'reason' => 'Rusak',
            'items' => [$sale->items()->sole()->id => 1],
        ])->assertSessionHas('success');

        $return = TransactionReturn::sole();
        $this->assertSame([50000, 30000], [$return->refund_total, $return->debt_reduction]);
        $this->assertSame(0, $customer->fresh()->debt);

        $this->actingAs($admin)->get(route('cash-closings.index'))->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['cash_refunds'] === 20000);
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()
            ->assertViewHas('byPaymentMethod', fn ($rows) => $rows->firstWhere('payment_method', 'credit')->total === 70000);
    }

    public function test_credit_sale_can_be_voided_only_while_unpaid(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $rice = $this->rice();

        $first = $this->buyOnCredit($admin, $customer, $rice);
        $this->actingAs($admin)->post(route('transactions.void', $first), ['reason' => 'Salah input']);
        $this->assertTrue($first->fresh()->isVoided());
        $this->assertSame(0, $customer->fresh()->debt);

        $second = $this->buyOnCredit($admin, $customer, $rice);
        $this->actingAs($admin)->post(route('customers.debt-payments.store', $customer), ['amount' => 10000, 'method' => 'cash']);
        $this->actingAs($admin)->post(route('transactions.void', $second), ['reason' => 'Salah input'])->assertSessionHas('error');

        $this->assertFalse($second->fresh()->isVoided());
        $this->assertSame(40000, $customer->fresh()->debt);
        $this->assertSame(19, $rice->fresh()->stock);
    }

    public function test_only_paid_debt_counts_as_money_in(): void
    {
        Carbon::setTestNow('2026-12-17 10:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $customer = Customer::factory()->create();
            $this->buyOnCredit($admin, $customer, $this->rice(), 2);
            $this->actingAs($admin)->post(route('customers.debt-payments.store', $customer), ['amount' => 40000, 'method' => 'cash']);

            $day = ['from' => '2026-12-17', 'to' => '2026-12-17'];
            $this->actingAs($admin)->get(route('reports.cash-flow', $day))->assertOk()
                ->assertViewHas('summary', fn (array $summary) => $summary['cash_in'] === 40000
                    && $summary['non_cash_in'] === 0
                    && $summary['credit_sales'] === 100000
                    && $summary['debt_paid'] === 40000);

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17', 'opening_cash' => 100000, 'counted_cash' => 140000,
            ])->assertSessionHasNoErrors();

            $closing = CashClosing::sole();
            $this->assertSame([0, 40000, 140000, 0], [
                $closing->cash_sales, $closing->cash_debt_payments, $closing->expected_cash, $closing->difference,
            ]);
            $this->actingAs($admin)->get(route('cash-closings.index', ['date' => '2026-12-17']))->assertOk()
                ->assertViewHas('summary', fn (array $summary) => $summary['non_cash_sales'] === 0 && $summary['credit_sales'] === 100000)
                ->assertSee('Kasbon dibayar tunai');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_customer_with_debt_cannot_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $this->buyOnCredit($admin, $customer, $this->rice());

        $this->actingAs($admin)->delete(route('customers.destroy', $customer))->assertSessionHas('error');
        $this->assertModelExists($customer);
    }

    public function test_whatsapp_links_carry_receipt_and_reminder(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create(['name' => 'Bu Wayan', 'phone' => '081234567890']);
        $sale = $this->buyOnCredit($admin, $customer, $this->rice());

        $receipt = 'https://wa.me/6281234567890?text='.rawurlencode('*POS*');
        $this->actingAs($admin)->get(route('transactions.show', $sale))->assertOk()->assertSee($receipt, false);
        $this->actingAs($admin)->get(route('debts.index'))->assertOk()
            ->assertSee(rawurlencode('Halo Bu Wayan'), false)
            ->assertSee(rawurlencode('Rp 50.000'), false);
        $this->actingAs($admin)->get(route('transactions.receipt', $sale))->assertOk()->assertSee('Sisa kasbon');
    }
}
