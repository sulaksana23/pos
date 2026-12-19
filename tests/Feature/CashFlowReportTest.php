<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CashFlowReportTest extends TestCase
{
    use RefreshDatabase;

    private function makeSale(User $user, string $receiptNo, int $total, string $method = 'cash', ?Carbon $at = null, string $status = Transaction::STATUS_COMPLETED): Transaction
    {
        $product = Product::firstOrCreate(
            ['sku' => 'SKU-FLOW'],
            ['name' => 'Kopi', 'price' => 10000, 'cost' => 5000, 'stock' => 100],
        );

        $isCash = $method === 'cash';
        $tendered = $isCash ? $total + 5000 : $total;

        $transaction = Transaction::create([
            'receipt_no' => $receiptNo,
            'user_id' => $user->id,
            'subtotal' => $total,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $total,
            'cash' => $tendered,
            'change' => $isCash ? 5000 : 0,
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

        $transaction->payments()->create(['method' => $method, 'amount' => $tendered]);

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
            'cost_total' => 0,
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

    public function test_kasir_cannot_access_cash_flow_report(): void
    {
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('reports.cash-flow'))->assertForbidden();
    }

    public function test_cash_flow_summary_combines_cash_non_cash_refunds_and_excludes_void(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();

            $cashSale = $this->makeSale($kasir, 'TRX-CF-0001', 36000, 'cash', Carbon::parse('2026-12-16 10:00:00'));
            $this->makeSale($kasir, 'TRX-CF-0002', 20000, 'qris', Carbon::parse('2026-12-16 11:00:00'));
            $this->makeSale($kasir, 'TRX-CF-0003', 50000, 'cash', Carbon::parse('2026-12-17 09:00:00'), Transaction::STATUS_VOID);
            $qrisSale = $this->makeSale($kasir, 'TRX-CF-0004', 15000, 'qris', Carbon::parse('2026-12-17 10:00:00'));

            // Refund tunai 18.000 (transaksi tunai) & refund QRIS 5.000.
            $this->makeReturn($cashSale, 18000, Carbon::parse('2026-12-16 12:00:00'));
            $this->makeReturn($qrisSale, 5000, Carbon::parse('2026-12-17 11:00:00'));

            $this->actingAs($admin)->get(route('reports.cash-flow', [
                'from' => '2026-12-16',
                'to' => '2026-12-17',
            ]))->assertOk()
                ->assertSee('Arus Kas')
                ->assertViewHas('summary', function (array $summary) {
                    // Tunai masuk: 41.000 tendered - 5.000 kembalian = 36.000 (hanya transaksi 16 Des).
                    // Non-tunai: 20.000 (16 Des) + 15.000 (17 Des) = 35.000.
                    // Refund tunai 18.000, refund non-tunai 5.000. Void dikecualikan.
                    return $summary['cash_in'] === 36000
                        && $summary['non_cash_in'] === 35000
                        && $summary['cash_refund'] === 18000
                        && $summary['non_cash_refund'] === 5000
                        && $summary['net'] === 48000
                        && $summary['sales_count'] === 3;
                })
                ->assertViewHas('daily', function (array $daily) {
                    return count($daily) === 2
                        && $daily[0]['date']->format('Y-m-d') === '2026-12-16'
                        && $daily[0]['cash_in'] === 36000
                        && $daily[0]['non_cash_in'] === 20000
                        && $daily[0]['cash_refund'] === 18000
                        && $daily[0]['net'] === 38000
                        && $daily[1]['date']->format('Y-m-d') === '2026-12-17'
                        && $daily[1]['cash_in'] === 0
                        && $daily[1]['non_cash_in'] === 15000
                        && $daily[1]['non_cash_refund'] === 5000
                        && $daily[1]['net'] === 10000;
                })
                ->assertViewHas('byMethod', function ($rows) {
                    $totals = $rows->pluck('total', 'method');

                    // Pembayaran kotor per metode (sebelum kembalian): tunai 41.000, QRIS 35.000.
                    return (int) $totals['cash'] === 41000
                        && (int) $totals['qris'] === 35000;
                });
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_cash_flow_defaults_to_current_month_and_validates_dates(): void
    {
        $admin = User::factory()->admin()->create();
        Carbon::setTestNow('2026-12-17 12:00:00');

        try {
            $this->actingAs($admin)->get(route('reports.cash-flow'))
                ->assertOk()
                ->assertViewHas('from', fn (Carbon $from) => $from->format('Y-m-d') === '2026-12-01')
                ->assertViewHas('to', fn (Carbon $to) => $to->format('Y-m-d') === '2026-12-17');

            $this->actingAs($admin)->get(route('reports.cash-flow', ['from' => 'bukan-tanggal']))
                ->assertSessionHasErrors('from');
        } finally {
            Carbon::setTestNow();
        }
    }
}
