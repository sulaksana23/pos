<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\QrisCharge;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\QrisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SelfOrderPaymentTest extends TestCase
{
    use RefreshDatabase;

    private DiningTable $table;

    private Product $coffee;

    /** Jawaban Midtrans saat ditanya status kodenya. */
    private string $midtrans = 'pending';

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.midtrans_server_key' => 'kunci-uji']);
        Setting::set('default_tax_rate', '10');
        Http::preventStrayRequests();
        Http::fake(fn ($request) => str_ends_with($request->url(), '/charge')
            ? Http::response(['qr_string' => '00020101021226'])
            : Http::response(['transaction_status' => $this->midtrans]));

        $this->table = DiningTable::create(['number' => '5', 'capacity' => 4, 'is_active' => true]);
        $this->coffee = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 4000, 'stock' => 10, 'is_active' => true]);
        $this->order(2);
    }

    private function order(int $qty): void
    {
        $this->postJson(route('self-order.store', $this->table->public_token), ['items' => [['product_id' => $this->coffee->id, 'qty' => $qty]]])->assertOk();
    }

    private function poll(): array
    {
        $this->travel(5)->seconds();

        return $this->getJson(route('self-order.status', $this->table->public_token))->assertOk()->json();
    }

    private function pay(): QrisCharge
    {
        $this->postJson(route('self-order.pay', $this->table->public_token))->assertOk()->assertJsonPath('open_bill.payment.status', 'pending');

        return QrisCharge::query()->latest('id')->firstOrFail();
    }

    private function notify(QrisCharge $charge): void
    {
        $this->postJson('/api/midtrans/notification', [
            'order_id' => $charge->order_id, 'status_code' => '200', 'gross_amount' => $charge->amount.'.00', 'transaction_status' => 'settlement',
            'signature_key' => QrisService::signature($charge->order_id, '200', $charge->amount.'.00', 'kunci-uji'),
        ])->assertOk();
    }

    public function test_a_customer_pays_the_table_order_and_it_becomes_a_sale(): void
    {
        $charge = $this->pay();
        $this->assertSame(22000, $charge->amount);
        $this->assertSame(0, Transaction::count());
        $this->assertSame(10, $this->coffee->refresh()->stock);

        // Meminta lagi memberi kode yang sama.
        $this->assertSame($charge->id, $this->pay()->id);
        $this->assertSame('pending', $this->poll()['open_bill']['payment']['status']);

        $this->midtrans = 'settlement';
        $this->assertSame(['open_bill' => null, 'paid' => true], $this->poll());

        $sale = Transaction::sole();
        $this->assertSame([22000, 'qris', '5', 'Pesanan QR'], [$sale->total, $sale->payment_method, $sale->table_number, $sale->user->name]);
        $this->assertSame($sale->id, (int) $charge->refresh()->transaction_id);
        $this->assertSame($sale->id, (int) KitchenTicket::sole()->transaction_id);
        $this->assertSame(8, $this->coffee->refresh()->stock);

        // Pemberitahuan yang menyusul tidak membuat penjualan kedua.
        $this->notify($charge);
        $this->assertSame(1, Transaction::count());
        $this->assertFalse((bool) $sale->user->active);
    }

    public function test_the_notification_alone_is_enough(): void
    {
        $this->notify($this->pay());

        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, OpenBill::count());
    }

    public function test_adding_items_replaces_the_code(): void
    {
        $first = $this->pay();
        $this->order(1);
        $second = $this->pay();

        $this->assertSame(QrisCharge::FAILED, $first->refresh()->status);
        $this->assertSame(33000, $second->amount);
    }

    public function test_money_that_no_longer_fits_is_finished_by_the_cashier(): void
    {
        $charge = $this->pay();
        $this->coffee->update(['price' => 15000]);
        $this->notify($charge);

        $this->assertSame(0, Transaction::count());
        $this->assertSame('paid', $this->poll()['open_bill']['payment']['status']);
        $this->postJson(route('self-order.pay', $this->table->public_token))->assertStatus(422);
        $this->postJson(route('self-order.cancel', $this->table->public_token))->assertStatus(422);

        $bill = OpenBill::sole();
        $this->actingAs(User::factory()->create());
        $this->assertSame(['id' => $charge->id, 'amount' => 22000], $bill->toPayload()['qris_paid']);

        $sale = ['open_bill_id' => $bill->id, 'tax_rate' => 10, 'items' => [['product_id' => $this->coffee->id, 'qty' => 2]]];
        $this->postJson(route('kasir.store'), [...$sale, 'cash' => 50000])->assertStatus(422);
        $this->postJson(route('kasir.store'), [...$sale, 'payments' => [
            ['method' => 'qris', 'amount' => 22000, 'qris_charge_id' => $charge->id],
            ['method' => 'cash', 'amount' => 11000],
        ]])->assertOk()->assertJsonPath('total', 33000);
        $this->assertSame(0, OpenBill::count());
    }

    public function test_the_cashier_cannot_charge_an_order_the_customer_just_paid(): void
    {
        $this->pay();
        $this->midtrans = 'settlement';

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'open_bill_id' => OpenBill::sole()->id, 'cash' => 50000, 'tax_rate' => 10,
            'items' => [['product_id' => $this->coffee->id, 'qty' => 2]],
        ])->assertStatus(422);

        $this->assertSame('qris', Transaction::sole()->payment_method);
    }

    public function test_paying_at_the_cashier_closes_the_code_and_late_money_is_reported(): void
    {
        $charge = $this->pay();
        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'open_bill_id' => OpenBill::sole()->id, 'cash' => 50000, 'tax_rate' => 10,
            'items' => [['product_id' => $this->coffee->id, 'qty' => 2]],
        ])->assertOk();
        $this->assertSame(QrisCharge::FAILED, $charge->refresh()->status);

        $this->notify($charge);
        $this->notify($charge);
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, ActivityLog::query()->where('action', 'qris.unmatched')->count());
    }

    public function test_the_page_hides_member_details_and_needs_a_server_key(): void
    {
        OpenBill::sole()->update(['customer_id' => Customer::factory()->create(['phone' => '0812999888'])->id]);
        $this->get(route('self-order.show', $this->table->public_token))->assertOk()->assertSee('Bayar dengan QRIS')->assertDontSee('0812999888');

        config(['pos.midtrans_server_key' => null]);
        $this->get(route('self-order.show', $this->table->public_token))->assertOk()->assertDontSee('Bayar dengan QRIS');
        $this->postJson(route('self-order.pay', $this->table->public_token))->assertStatus(422);
    }
}
