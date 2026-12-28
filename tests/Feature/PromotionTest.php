<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Promotion;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromotionTest extends TestCase
{
    use RefreshDatabase;

    private Product $coffee;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::set('timezone', 'Asia/Makassar');
        $this->coffee = Product::create([
            'sku' => 'KP-1', 'name' => 'Kopi', 'category' => 'Minuman', 'price' => 10000, 'cost' => 4000, 'stock' => 100, 'is_active' => true,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function promotion(array $overrides = []): Promotion
    {
        return Promotion::create([
            'name' => 'Beli 2 gratis 1', 'kind' => Promotion::FREE_ITEMS, 'product_id' => $this->coffee->id,
            'buy_qty' => 2, 'free_qty' => 1, 'percent' => 0, 'is_active' => true, ...$overrides,
        ]);
    }

    private function sell(int $qty, int $discount = 0): Transaction
    {
        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $this->coffee->id, 'qty' => $qty, 'discount' => $discount]], 'cash' => 1000000,
        ])->assertOk();

        return Transaction::with('items')->latest('id')->firstOrFail();
    }

    public function test_admins_manage_promotions(): void
    {
        $this->actingAs(User::factory()->create())->get(route('promotions.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());

        $this->post(route('promotions.store'), ['name' => 'Happy hour', 'kind' => 'percent', 'category' => 'Minuman', 'percent' => 20, 'start_time' => '15:00', 'end_time' => '17:00'])->assertSessionHasNoErrors();
        $this->post(route('promotions.store'), ['name' => 'Kosong', 'kind' => 'free_items'])->assertSessionHasErrors(['buy_qty', 'free_qty']);
        $this->post(route('promotions.store'), ['name' => 'Setengah', 'kind' => 'percent', 'percent' => 10, 'start_time' => '15:00'])->assertSessionHasErrors('end_time');

        $promotion = Promotion::sole();
        $this->get(route('promotions.index', ['edit' => $promotion->id]))->assertOk()->assertSee('Ubah Happy hour')->assertSee('Diskon 20%')->assertSee('Kategori Minuman');
        $this->put(route('promotions.update', $promotion), ['name' => 'Happy hour', 'kind' => 'percent', 'percent' => 25, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame([25, false], [$promotion->refresh()->percent, $promotion->is_active]);
        $this->delete(route('promotions.destroy', $promotion))->assertSessionHas('success');
        $this->assertSame(0, Promotion::count());
    }

    public function test_free_items_come_off_the_line_and_the_receipt_says_why(): void
    {
        $this->promotion();
        $sale = $this->sell(7);

        $this->assertSame([70000, 20000, 50000], [$sale->subtotal, $sale->discount, $sale->total]);
        $this->assertSame('Beli 2 gratis 1', $sale->items[0]->promotion);
        $this->get(route('transactions.receipt', $sale))->assertOk()->assertSee('Promo Beli 2 gratis 1');
        $this->assertNull($this->sell(2)->items[0]->promotion);
    }

    public function test_only_the_best_promotion_applies(): void
    {
        $this->promotion();
        $this->promotion(['name' => 'Semua 50%', 'kind' => Promotion::PERCENT, 'product_id' => null, 'buy_qty' => 0, 'free_qty' => 0, 'percent' => 50]);

        $sale = $this->sell(3);
        $this->assertSame([15000, 'Semua 50%'], [$sale->total, $sale->items[0]->promotion]);
        // Diskon manual dihitung dulu, jadi promo tidak pernah membuat harga minus.
        $this->assertSame(0, $this->sell(1, 9000)->total);
    }

    public function test_happy_hour_follows_the_store_clock_past_midnight(): void
    {
        $this->promotion(['kind' => Promotion::PERCENT, 'percent' => 10, 'buy_qty' => 0, 'free_qty' => 0, 'start_time' => '22:00', 'end_time' => '02:00']);

        foreach (['21:59' => 0, '22:00' => 1000, '01:59' => 1000, '02:00' => 0] as $time => $discount) {
            Carbon::setTestNow(Carbon::parse("2026-12-20 {$time}", 'Asia/Makassar'));
            $this->assertSame($discount, $this->sell(1)->discount, $time);
        }
    }

    public function test_dates_and_the_switch_end_a_promotion(): void
    {
        $promotion = $this->promotion(['starts_on' => '2026-12-10', 'ends_on' => '2026-12-12']);

        foreach (['2026-12-09' => 0, '2026-12-10' => 1, '2026-12-12' => 1, '2026-12-13' => 0] as $day => $running) {
            Carbon::setTestNow(Carbon::parse("{$day} 12:00", 'Asia/Makassar'));
            $this->assertCount($running, Promotion::running(), $day);
        }

        Carbon::setTestNow(Carbon::parse('2026-12-11 12:00', 'Asia/Makassar'));
        $promotion->update(['is_active' => false]);
        $this->assertCount(0, Promotion::running());
    }
}
