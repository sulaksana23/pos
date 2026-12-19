<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private function makeTransaction(User $user, string $receiptNo, string $date, int $price, int $cost, int $qty): Transaction
    {
        $product = Product::create([
            'sku' => 'SKU-'.$receiptNo,
            'name' => 'Kopi Susu',
            'price' => $price,
            'cost' => $cost,
            'stock' => 10,
        ]);

        $subtotal = $price * $qty;

        $transaction = Transaction::create([
            'receipt_no' => $receiptNo,
            'user_id' => $user->id,
            'subtotal' => $subtotal,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $subtotal,
            'cash' => $subtotal,
            'change' => 0,
        ]);

        $transaction->created_at = Carbon::parse($date);
        $transaction->save();

        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Kopi Susu',
            'price' => $price,
            'cost' => $cost,
            'qty' => $qty,
            'subtotal' => $subtotal,
        ]);

        return $transaction;
    }

    public function test_kasir_cannot_access_reports(): void
    {
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('reports.export'))->assertForbidden();
    }

    public function test_admin_sees_report_summary_for_period(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Admin Toko']);
        $kasir = User::factory()->create(['name' => 'Kasir A']);

        $this->makeTransaction($kasir, 'TRX-IN-0001', '2026-12-10 10:00:00', 18000, 9000, 2);
        $this->makeTransaction($kasir, 'TRX-IN-0002', '2026-12-11 10:00:00', 10000, 4000, 1);
        $this->makeTransaction($kasir, 'TRX-OUT-0001', '2026-10-01 10:00:00', 50000, 20000, 1);

        $response = $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]));

        $response->assertOk()
            ->assertDontSee('Rp 96.000')
            ->assertViewHas('summary', function (array $summary) {
                // 36.000 + 10.000 = 46.000; modal 18.000 + 4.000 = 22.000; laba 24.000.
                return $summary['revenue'] === 46000
                    && $summary['gross'] === 46000
                    && $summary['discount'] === 0
                    && $summary['tax'] === 0
                    && $summary['count'] === 2
                    && $summary['items_sold'] === 3
                    && $summary['cost'] === 22000
                    && $summary['profit'] === 24000
                    && $summary['average'] === 23000;
            })
            ->assertViewHas('topProducts', fn ($products) => $products->first()->qty_sum === 3)
            ->assertViewHas('byCashier', fn ($cashiers) => $cashiers->first()->cashier === 'Kasir A'
                && (int) $cashiers->first()->trx_count === 2);
    }

    public function test_admin_can_export_report_csv(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Kasir A']);

        $this->makeTransaction($kasir, 'TRX-EXP-0001', '2026-12-10 10:00:00', 18000, 9000, 2);

        $response = $this->actingAs($admin)->get(route('reports.export', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $content = $response->streamedContent();

        $this->assertStringContainsString('"No. Struk",Tanggal,Kasir,Metode,Produk,Harga,Modal,Qty,"Diskon Item",Subtotal,Laba', $content);
        $this->assertStringContainsString('Tunai', $content);
        $this->assertStringContainsString('TRX-EXP-0001', $content);
        $this->assertStringContainsString('Kasir A', $content);
        $this->assertStringContainsString('Kopi Susu', $content);

        // Baris: 18000,9000,2,0,36000,18000
        $this->assertStringContainsString('18000,9000,2,0,36000,18000', $content);
    }

    public function test_export_subtracts_returned_quantities(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Kasir A']);

        $transaction = $this->makeTransaction($kasir, 'TRX-RET-0001', '2026-12-10 10:00:00', 18000, 9000, 3);
        $item = $transaction->items()->firstOrFail();

        // Retur 1 dari 3 -> sisa 2 terjual, subtotal 36.000, laba 18.000.
        $return = TransactionReturn::create([
            'transaction_id' => $transaction->id,
            'user_id' => $admin->id,
            'reason' => 'Retur satu',
            'gross_amount' => 18000,
            'discount_share' => 0,
            'tax_share' => 0,
            'refund_total' => 18000,
            'cost_total' => 9000,
        ]);
        $return->created_at = Carbon::parse('2026-12-11 10:00:00');
        $return->save();
        $return->items()->create([
            'transaction_item_id' => $item->id,
            'product_id' => $item->product_id,
            'product_name' => $item->product_name,
            'price' => 18000,
            'cost' => 9000,
            'qty' => 1,
            'subtotal' => 18000,
        ]);

        // Transaksi yang seluruh barangnya diretur tidak muncul di ekspor.
        $full = $this->makeTransaction($kasir, 'TRX-FULL-0001', '2026-12-10 11:00:00', 10000, 4000, 1);
        $fullItem = $full->items()->firstOrFail();
        $fullReturn = TransactionReturn::create([
            'transaction_id' => $full->id,
            'user_id' => $admin->id,
            'reason' => 'Retur penuh',
            'gross_amount' => 10000,
            'discount_share' => 0,
            'tax_share' => 0,
            'refund_total' => 10000,
            'cost_total' => 4000,
        ]);
        $fullReturn->created_at = Carbon::parse('2026-12-11 11:00:00');
        $fullReturn->save();
        $fullReturn->items()->create([
            'transaction_item_id' => $fullItem->id,
            'product_id' => $fullItem->product_id,
            'product_name' => $fullItem->product_name,
            'price' => 10000,
            'cost' => 4000,
            'qty' => 1,
            'subtotal' => 10000,
        ]);

        $content = $this->actingAs($admin)->get(route('reports.export', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->streamedContent();

        $this->assertStringContainsString('18000,9000,2,0,36000,18000', $content);
        $this->assertStringNotContainsString('TRX-FULL-0001', $content);
    }

    public function test_report_counts_discount_and_tax_and_profit_uses_net_sales(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();

        $product = Product::create([
            'sku' => 'SKU-DISC',
            'name' => 'Paket Hemat',
            'price' => 50000,
            'cost' => 20000,
            'stock' => 10,
        ]);

        // Subtotal 50.000, diskon 5.000, PPN 11% dari 45.000 = 4.950, total 49.950.
        $transaction = Transaction::create([
            'receipt_no' => 'TRX-DISC-0001',
            'user_id' => $kasir->id,
            'subtotal' => 50000,
            'discount' => 5000,
            'tax_rate' => 11,
            'tax' => 4950,
            'total' => 49950,
            'cash' => 50000,
            'change' => 50,
            'payment_method' => 'cash',
        ]);
        $transaction->created_at = Carbon::parse('2026-12-10 10:00:00');
        $transaction->save();
        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Paket Hemat',
            'price' => 50000,
            'cost' => 20000,
            'qty' => 1,
            'subtotal' => 50000,
        ]);

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->assertOk()->assertViewHas('summary', function (array $summary) {
            // Omzet = total dibayar (49.950); laba = (50.000 - 5.000) - 20.000 = 25.000.
            return $summary['revenue'] === 49950
                && $summary['gross'] === 50000
                && $summary['discount'] === 5000
                && $summary['tax'] === 4950
                && $summary['cost'] === 20000
                && $summary['profit'] === 25000;
        });
    }

    public function test_payment_method_breakdown_uses_split_payments_and_subtracts_change_from_cash(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = Product::create([
            'sku' => 'SKU-SPLIT',
            'name' => 'Kopi',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
        ]);

        // Total 36.000: tunai diterima 30.000, QRIS 10.000, kembalian 4.000.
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
        $transaction->created_at = Carbon::parse('2026-12-10 10:00:00');
        $transaction->save();
        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Kopi',
            'price' => 18000,
            'cost' => 9000,
            'qty' => 2,
            'subtotal' => 36000,
        ]);
        $transaction->payments()->createMany([
            ['method' => 'cash', 'amount' => 30000],
            ['method' => 'qris', 'amount' => 10000],
        ]);

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->assertOk()->assertViewHas('byPaymentMethod', function ($rows) {
            $totals = $rows->pluck('total', 'payment_method');

            // Kas tunai bersih = 30.000 - kembalian 4.000 = 26.000; QRIS 10.000.
            return (int) $totals['cash'] === 26000
                && (int) $totals['qris'] === 10000;
        });
    }

    public function test_report_defaults_to_current_month_and_rejects_invalid_date(): void
    {
        $admin = User::factory()->admin()->create();
        Carbon::setTestNow('2026-12-17 12:00:00');

        try {
            $this->actingAs($admin)->get(route('reports.index'))
                ->assertOk()
                ->assertViewHas('from', fn (Carbon $from) => $from->format('Y-m-d') === '2026-12-01')
                ->assertViewHas('to', fn (Carbon $to) => $to->format('Y-m-d') === '2026-12-17');

            $this->actingAs($admin)->get(route('reports.index', ['from' => 'bukan-tanggal']))
                ->assertRedirect()
                ->assertSessionHasErrors('from');
        } finally {
            Carbon::setTestNow();
        }
    }
}
