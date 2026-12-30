<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\Promotion;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OfflineSaleTest extends TestCase
{
    use RefreshDatabase;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->coffee = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 10000, 'cost' => 4000, 'stock' => 2, 'is_active' => true]);
        $this->actingAs(User::factory()->create());
    }

    /**
     * @return array<string, mixed>
     */
    private function sale(array $extra = []): array
    {
        return [
            'client_id' => 'a1b2c3',
            'session_key' => auth()->id().'-1',
            'expected_total' => 20000,
            'sold_at' => now()->subHours(3)->toISOString(),
            'items' => [['product_id' => $this->coffee->id, 'qty' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 20000]],
            ...$extra,
        ];
    }

    public function test_a_sale_sent_twice_is_saved_once_with_its_own_time(): void
    {
        $this->freezeSecond();
        $first = $this->postJson(route('kasir.store'), $this->sale())->assertOk()->json('receipt_no');
        // Stoknya sudah habis oleh penjualan ini sendiri, tetapi kiriman ulang tetap diterima.
        $this->postJson(route('kasir.store'), $this->sale())->assertOk()->assertJsonPath('receipt_no', $first);

        $this->assertTrue(Transaction::sole()->created_at->equalTo(now()->subHours(3)));
        $this->assertSame(0, $this->coffee->refresh()->stock);
        // Sudah lama disajikan, jadi dapur tidak diberi tahu.
        $this->assertSame(0, KitchenTicket::count());

        $this->postJson(route('kasir.store'), $this->sale(['expected_total' => 5000]))->assertStatus(422);
    }

    public function test_the_time_stays_within_a_week_and_never_in_the_future(): void
    {
        $this->freezeSecond();
        $one = ['items' => [['product_id' => $this->coffee->id, 'qty' => 1]], 'expected_total' => 10000];
        $this->postJson(route('kasir.store'), $this->sale([...$one, 'sold_at' => now()->addDay()->toISOString()]))->assertOk();
        $this->postJson(route('kasir.store'), $this->sale([...$one, 'client_id' => 'lama', 'sold_at' => now()->subMonth()->toISOString()]))->assertOk();

        [$future, $old] = Transaction::query()->orderBy('id')->get();
        $this->assertTrue($future->created_at->equalTo(now()));
        $this->assertTrue($old->created_at->equalTo(now()->subDays(7)));
    }

    public function test_promotions_follow_the_time_of_sale_and_changed_prices_follow_the_receipt(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        Promotion::create(['name' => 'Pagi', 'kind' => 'percent', 'percent' => 50, 'is_active' => true, 'ends_on' => '2027-02-28']);

        $yesterday = ['sold_at' => '2027-02-28T08:00:00Z'];
        $this->postJson(route('kasir.store'), $this->sale([...$yesterday, 'expected_total' => 10000]))->assertOk()->assertJsonPath('total', 10000);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'transaction.offline_review']);

        // Struk mencetak harga penuh dan stoknya sudah habis: tetap tercatat, lalu diperiksa admin.
        $this->postJson(route('kasir.store'), $this->sale([...$yesterday, 'client_id' => 'dua']))->assertOk()->assertJsonPath('total', 20000);
        $this->assertSame(-2, $this->coffee->refresh()->stock);
        $review = ActivityLog::where('action', 'transaction.offline_review')->sole()->description;
        $this->assertStringContainsString('stok minus: Kopi', $review);
        $this->assertStringContainsString('mengikuti struk', $review);

        // Total di atas harga normal tidak mungkin berasal dari struk.
        $this->postJson(route('kasir.store'), $this->sale([...$yesterday, 'client_id' => 'tiga', 'expected_total' => 20001, 'payments' => [['method' => 'cash', 'amount' => 30000]]]))->assertStatus(422);
    }

    public function test_a_sale_of_another_user_or_branch_is_refused(): void
    {
        $this->postJson(route('kasir.store'), $this->sale(['session_key' => '999-1']))->assertStatus(422);
        $this->assertSame(0, Transaction::count());
    }
}
