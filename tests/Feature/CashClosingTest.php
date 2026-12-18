<?php

namespace Tests\Feature;

use App\Models\CashClosing;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CashClosingTest extends TestCase
{
    use RefreshDatabase;

    private function makeSale(User $user, string $receiptNo, int $total, string $method = 'cash', ?Carbon $at = null, string $status = Transaction::STATUS_COMPLETED): Transaction
    {
        $product = Product::create([
            'sku' => 'SKU-'.$receiptNo,
            'name' => 'Kopi',
            'price' => 10000,
            'cost' => 5000,
            'stock' => 10,
        ]);

        $transaction = Transaction::create([
            'receipt_no' => $receiptNo,
            'user_id' => $user->id,
            'subtotal' => $total,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $total,
            'cash' => $method === 'cash' ? $total : $total,
            'change' => 0,
            'payment_method' => $method,
            'status' => $status,
        ]);

        if ($at) {
            $transaction->created_at = $at;
            $transaction->save();
        }

        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Kopi',
            'price' => $total,
            'cost' => 5000,
            'qty' => 1,
            'subtotal' => $total,
        ]);

        $transaction->payments()->create([
            'method' => $method,
            'amount' => $total,
        ]);

        return $transaction;
    }

    private function makeReturn(Transaction $transaction, int $refund, ?Carbon $at = null): TransactionReturn
    {
        $item = $transaction->items()->firstOrFail();

        $return = TransactionReturn::create([
            'transaction_id' => $transaction->id,
            'user_id' => $transaction->user_id,
            'reason' => 'Retur',
            'gross_amount' => $refund,
            'discount_share' => 0,
            'tax_share' => 0,
            'refund_total' => $refund,
            'cost_total' => 5000,
        ]);

        $return->items()->create([
            'transaction_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'price' => $item->price,
            'cost' => $item->cost,
            'qty' => 1,
            'subtotal' => $refund,
        ]);

        if ($at) {
            $return->created_at = $at;
            $return->save();
        }

        return $return;
    }

    public function test_admin_can_close_cashier_and_cash_summary_excludes_non_cash_void_and_subtracts_refunds(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();

            $cashSale = $this->makeSale($kasir, 'TRX-A-0001', 36000, 'cash');
            $this->makeSale($kasir, 'TRX-B-0001', 20000, 'qris');
            $this->makeSale($kasir, 'TRX-C-0001', 50000, 'cash', null, Transaction::STATUS_VOID);
            $this->makeReturn($cashSale, 18000);

            // Retur dari transaksi non-tunai tidak mengurangi uang laci.
            $qrisSale = $this->makeSale($kasir, 'TRX-D-0001', 15000, 'qris');
            $this->makeReturn($qrisSale, 5000);

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17',
                'opening_cash' => 100000,
                'counted_cash' => 118000,
                'note' => 'Pas',
            ])->assertRedirect(route('cash-closings.index', ['date' => '2026-12-17']))
                ->assertSessionHas('success');

            $closing = CashClosing::firstOrFail();
            $this->assertSame('2026-12-17', $closing->date->format('Y-m-d'));
            $this->assertSame($admin->id, $closing->user_id);
            $this->assertSame(100000, $closing->opening_cash);
            $this->assertSame(36000, $closing->cash_sales);
            $this->assertSame(18000, $closing->cash_refunds);
            $this->assertSame(118000, $closing->expected_cash);
            $this->assertSame(118000, $closing->counted_cash);
            $this->assertSame(0, $closing->difference);
            $this->assertSame('Pas', $closing->note);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_split_payment_cash_portion_counts_and_change_is_subtracted(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();
            $product = Product::create([
                'sku' => 'SKU-SPLIT',
                'name' => 'Kopi',
                'price' => 18000,
                'cost' => 9000,
                'stock' => 10,
            ]);

            // Total 36.000; tunai 30.000 + QRIS 10.000, kembalian 4.000.
            $transaction = Transaction::create([
                'receipt_no' => 'TRX-SPLIT-0001',
                'user_id' => $kasir->id,
                'subtotal' => 36000,
                'discount' => 0,
                'tax_rate' => 0,
                'tax' => 0,
                'total' => 36000,
                'cash' => 40000,
                'change' => 4000,
                'payment_method' => 'mixed',
            ]);
            $transaction->payments()->createMany([
                ['method' => 'cash', 'amount' => 30000],
                ['method' => 'qris', 'amount' => 10000],
            ]);

            $this->actingAs($admin)->get(route('cash-closings.index', ['date' => '2026-12-17']))
                ->assertOk()
                ->assertViewHas('summary', function (array $summary) {
                    return $summary['cash_sales'] === 26000
                        && $summary['non_cash_sales'] === 10000;
                });
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_difference_is_stored_when_counted_cash_is_less_or_more(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();
            $this->makeSale($kasir, 'TRX-A-0001', 50000, 'cash');

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17',
                'opening_cash' => 100000,
                'counted_cash' => 142000,
            ])->assertSessionHas('success');

            $closing = CashClosing::firstOrFail();
            $this->assertSame(-8000, $closing->difference);
            $this->assertSame('Kurang', $closing->differenceLabel());

            // Tanggal lain lebih: buat data kemarin.
            $this->makeSale($kasir, 'TRX-B-0001', 20000, 'cash', Carbon::parse('2026-12-16 10:00:00'));

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-16',
                'opening_cash' => 0,
                'counted_cash' => 25000,
            ])->assertSessionHas('success');

            $second = CashClosing::whereDate('date', '2026-12-16')->firstOrFail();
            $this->assertSame(5000, $second->difference);
            $this->assertSame('Lebih', $second->differenceLabel());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_same_date_cannot_be_closed_twice(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17',
                'opening_cash' => 0,
                'counted_cash' => 0,
            ])->assertRedirect(route('cash-closings.index', ['date' => '2026-12-17']));

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17',
                'opening_cash' => 0,
                'counted_cash' => 0,
            ])->assertSessionHasErrors('date');

            $this->assertSame(1, CashClosing::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_validation_rejects_future_date_and_negative_amounts(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-18',
                'opening_cash' => -1,
                'counted_cash' => -5,
            ])->assertSessionHasErrors(['date', 'opening_cash', 'counted_cash']);

            $this->assertSame(0, CashClosing::count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_kasir_cannot_access_cash_closings(): void
    {
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('cash-closings.index'))->assertForbidden();
        $this->actingAs($kasir)->post(route('cash-closings.store'), [
            'date' => '2026-12-17',
            'opening_cash' => 0,
            'counted_cash' => 0,
        ])->assertForbidden();
    }

    public function test_page_shows_summary_for_selected_date_and_history(): void
    {
        Carbon::setTestNow('2026-12-17 21:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();
            $this->makeSale($kasir, 'TRX-A-0001', 50000, 'cash');
            $this->makeSale($kasir, 'TRX-B-0001', 10000, 'cash', Carbon::parse('2026-12-16 10:00:00'));

            $this->actingAs($admin)->post(route('cash-closings.store'), [
                'date' => '2026-12-17',
                'opening_cash' => 50000,
                'counted_cash' => 100000,
                'note' => 'Lengkap',
            ]);

            $this->actingAs($admin)->get(route('cash-closings.index', ['date' => '2026-12-17']))
                ->assertOk()
                ->assertSee('Sudah ditutup')
                ->assertSee('Lengkap')
                ->assertViewHas('summary', fn (array $summary) => $summary['cash_sales'] === 50000
                    && $summary['transaction_count'] === 1)
                ->assertViewHas('closing', fn ($closing) => $closing !== null && $closing->difference === 0);

            $this->actingAs($admin)->get(route('cash-closings.index', ['date' => '2026-12-16']))
                ->assertOk()
                ->assertSee('Belum ditutup')
                ->assertViewHas('summary', fn (array $summary) => $summary['cash_sales'] === 10000)
                ->assertViewHas('closing', fn ($closing) => $closing === null);
        } finally {
            Carbon::setTestNow();
        }
    }
}
