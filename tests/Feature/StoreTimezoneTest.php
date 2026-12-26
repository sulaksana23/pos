<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StoreTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * Penjualan tunai pada waktu UTC tertentu.
     */
    private function sale(User $user, string $receiptNo, string $utc): Transaction
    {
        $transaction = Transaction::create([
            'receipt_no' => $receiptNo,
            'user_id' => $user->id,
            'subtotal' => 20000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 20000,
            'cash' => 20000,
            'change' => 0,
        ]);
        $transaction->payments()->create(['method' => 'cash', 'amount' => 20000]);
        $transaction->created_at = Carbon::parse($utc);
        $transaction->save();

        return $transaction;
    }

    public function test_admin_can_choose_store_timezone(): void
    {
        $admin = User::factory()->admin()->create();
        $form = ['store_name' => 'Kedai Bayu', 'default_tax_rate' => 0];

        $this->actingAs($admin)->put(route('settings.update'), [...$form, 'timezone' => 'Asia/Jayapura'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Asia/Jayapura', Setting::timezone());

        $this->actingAs($admin)->put(route('settings.update'), [...$form, 'timezone' => 'Europe/London'])
            ->assertSessionHasErrors('timezone');
        $this->assertSame('Asia/Jayapura', Setting::timezone());

        $this->actingAs($admin)->get(route('settings.edit'))->assertOk()->assertSee('WIT (Jayapura)');
    }

    public function test_early_morning_sale_counts_for_the_local_day(): void
    {
        Carbon::setTestNow('2026-12-17 23:30:00');
        Setting::set('timezone', 'Asia/Makassar');
        $admin = User::factory()->admin()->create();

        // 18 Desember 07:00 WITA, tetapi masih tanggal 17 di UTC.
        $morning = $this->sale($admin, 'TRX-PAGI', '2026-12-17 23:00:00');
        $this->sale($admin, 'TRX-KEMARIN', '2026-12-17 15:59:00');

        $this->assertSame('2026-12-17 23:00:00', $morning->fresh()->getRawOriginal('created_at'));

        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertViewHas('weekly', fn ($weekly) => $weekly[5]['total'] === 20000 && $weekly[6]['total'] === 20000);

        $day = ['from' => '2026-12-18', 'to' => '2026-12-18'];

        $this->actingAs($admin)->get(route('reports.index', $day))->assertOk()
            ->assertViewHas('daily', fn ($daily) => count($daily) === 1 && $daily[0]['total'] === 20000);
        $this->actingAs($admin)->get(route('reports.cash-flow', $day))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary['cash_in'] === 20000 && $summary['sales_count'] === 1);
        $this->actingAs($admin)->get(route('transactions.index', $day))->assertOk()
            ->assertSee('TRX-PAGI')
            ->assertDontSee('TRX-KEMARIN');
        $this->actingAs($admin)->get(route('cash-closings.index'))->assertOk()
            ->assertViewHas('date', fn ($date) => $date->toDateString() === '2026-12-18')
            ->assertViewHas('summary', fn ($summary) => $summary['cash_sales'] === 20000);
        $this->actingAs($admin)->get(route('transactions.receipt', $morning))->assertOk()
            ->assertSee('18/12/2026 07:00');
    }

    public function test_receipt_number_follows_the_local_date(): void
    {
        Carbon::setTestNow('2026-12-17 16:30:00');
        $kasir = User::factory()->create();
        $product = Product::create(['sku' => 'KP-1', 'name' => 'Kopi', 'price' => 18000, 'cost' => 9000, 'stock' => 10]);

        foreach ([
            'Asia/Jakarta' => 'TRX-20261217-0001',
            'Asia/Makassar' => 'TRX-20261218-0001',
            'Asia/Jayapura' => 'TRX-20261218-0002',
        ] as $timezone => $receiptNo) {
            Setting::set('timezone', $timezone);

            $this->actingAs($kasir)->postJson(route('kasir.store'), [
                'items' => [['product_id' => $product->id, 'qty' => 1]],
                'cash' => 20000,
            ])->assertSuccessful();

            $this->assertSame($receiptNo, Transaction::latest('id')->value('receipt_no'));
        }
    }
}
