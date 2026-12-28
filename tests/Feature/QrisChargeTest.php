<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\QrisCharge;
use App\Models\Transaction;
use App\Models\User;
use App\Services\QrisService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class QrisChargeTest extends TestCase
{
    use RefreshDatabase;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        config(['pos.midtrans_server_key' => 'kunci-uji']);
        Http::preventStrayRequests();
        $this->coffee = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 4000, 'stock' => 100, 'is_active' => true]);
        $this->actingAs(User::factory()->create());
    }

    private function charge(string $status = QrisCharge::PENDING, int $amount = 10000): QrisCharge
    {
        return QrisCharge::create(['order_id' => 'POS-'.uniqid(), 'user_id' => auth()->id(), 'amount' => $amount, 'qr_string' => '000201', 'status' => $status]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sale(QrisCharge $charge): array
    {
        return [
            'items' => [['product_id' => $this->coffee->id, 'qty' => 1]],
            'payments' => [['method' => 'qris', 'amount' => 10000, 'qris_charge_id' => $charge->id]],
        ];
    }

    public function test_a_code_is_made_and_followed_until_paid(): void
    {
        Http::fakeSequence('api.sandbox.midtrans.com/*')
            ->push(['qr_string' => str_repeat('00020101021226', 20)])
            ->push(['transaction_status' => 'pending'])
            ->push(['transaction_status' => 'settlement']);

        $id = $this->postJson(route('qris-charges.store'), ['amount' => 10000])->assertOk()
            ->assertJsonPath('status', 'pending')->assertJsonPath('amount', 10000)->json('id');
        $this->getJson(route('qris-charges.show', $id))->assertJsonPath('status', 'pending');
        $this->getJson(route('qris-charges.show', $id))->assertJsonPath('status', 'paid');
        // Yang sudah lunas tidak ditanyakan lagi.
        $this->getJson(route('qris-charges.show', $id))->assertJsonPath('status', 'paid');
        Http::assertSentCount(3);
    }

    public function test_refusals_and_a_missing_key_are_explained(): void
    {
        Http::fake(['*' => Http::response(['status_message' => 'Merchant belum aktif'])]);
        $this->postJson(route('qris-charges.store'), ['amount' => 10000])->assertStatus(422)->assertJsonPath('message', 'Midtrans menolak QRIS: Merchant belum aktif');

        config(['pos.midtrans_server_key' => null]);
        $this->postJson(route('qris-charges.store'), ['amount' => 10000])->assertStatus(422);
        $this->assertSame(0, QrisCharge::count());
    }

    public function test_a_paid_code_pays_for_exactly_one_sale(): void
    {
        $paid = $this->charge(QrisCharge::PAID);

        $this->postJson(route('kasir.store'), $this->sale($this->charge()))->assertStatus(422);
        $this->postJson(route('kasir.store'), $this->sale($this->charge(QrisCharge::PAID, 9000)))->assertStatus(422);
        $this->postJson(route('kasir.store'), $this->sale($paid))->assertOk();
        $this->assertSame(Transaction::sole()->id, (int) $paid->refresh()->transaction_id);
        $this->postJson(route('kasir.store'), $this->sale($paid))->assertStatus(422);
        $this->assertSame([1, 99], [Transaction::count(), $this->coffee->refresh()->stock]);
    }

    public function test_only_signed_notifications_count(): void
    {
        $charge = $this->charge();
        $payload = ['order_id' => $charge->order_id, 'status_code' => '200', 'gross_amount' => '10000.00', 'transaction_status' => 'settlement'];
        auth()->logout();

        $this->postJson('/api/midtrans/notification', [...$payload, 'signature_key' => 'palsu'])->assertForbidden();
        $this->postJson('/api/midtrans/notification', $payload)->assertForbidden();
        $this->assertSame(QrisCharge::PENDING, $charge->refresh()->status);

        $signature = QrisService::signature($charge->order_id, '200', '10000.00', 'kunci-uji');
        $this->postJson('/api/midtrans/notification', [...$payload, 'signature_key' => $signature])->assertOk();
        $this->assertSame(QrisCharge::PAID, $charge->refresh()->status);
    }
}
