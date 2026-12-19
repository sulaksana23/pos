<?php

namespace Tests\Feature;

use App\Models\CashClosing;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    use RefreshDatabase;

    private function makeExpense(array $attributes = []): Expense
    {
        $user = User::factory()->admin()->create();

        return Expense::create(array_merge([
            'date' => '2026-12-10',
            'category' => 'listrik',
            'description' => 'Tagihan listrik',
            'amount' => 250000,
            'payment_method' => 'cash',
            'note' => null,
            'user_id' => $user->id,
        ], $attributes));
    }

    public function test_kasir_cannot_manage_expenses(): void
    {
        $kasir = User::factory()->create();
        $expense = $this->makeExpense();

        $this->actingAs($kasir)->get(route('expenses.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('expenses.create'))->assertForbidden();
        $this->actingAs($kasir)->post(route('expenses.store'), [
            'date' => '2026-12-10',
            'category' => 'listrik',
            'description' => 'Coba',
            'amount' => 1000,
        ])->assertForbidden();
        $this->actingAs($kasir)->get(route('expenses.edit', $expense))->assertForbidden();
        $this->actingAs($kasir)->put(route('expenses.update', $expense), [
            'date' => '2026-12-10',
            'category' => 'listrik',
            'description' => 'Coba',
            'amount' => 1000,
        ])->assertForbidden();
        $this->actingAs($kasir)->delete(route('expenses.destroy', $expense))->assertForbidden();

        $this->assertSame(1, Expense::count());
        $this->assertSame(250000, $expense->fresh()->amount);
    }

    public function test_admin_can_create_update_and_delete_expense(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'date' => '2026-12-15',
            'category' => 'sewa',
            'description' => ' Sewa lapak Desember ',
            'amount' => 1500000,
            'payment_method' => 'transfer',
            'note' => ' Bayar transfer ',
        ])->assertRedirect(route('expenses.index'))->assertSessionHas('success');

        $expense = Expense::firstOrFail();
        $this->assertSame('2026-12-15', $expense->date->format('Y-m-d'));
        $this->assertSame('sewa', $expense->category);
        $this->assertSame('Sewa lapak Desember', $expense->description);
        $this->assertSame(1500000, $expense->amount);
        $this->assertSame('transfer', $expense->payment_method);
        $this->assertSame('Transfer', $expense->methodLabel());
        $this->assertFalse($expense->isCash());
        $this->assertSame('Bayar transfer', $expense->note);
        $this->assertSame($admin->id, $expense->user_id);

        $this->actingAs($admin)->put(route('expenses.update', $expense), [
            'date' => '2026-12-16',
            'category' => 'gaji',
            'description' => 'Gaji karyawan',
            'amount' => 2000000,
            'payment_method' => 'qris',
        ])->assertRedirect(route('expenses.index'))->assertSessionHas('success');

        $expense->refresh();
        $this->assertSame('2026-12-16', $expense->date->format('Y-m-d'));
        $this->assertSame('gaji', $expense->category);
        $this->assertSame('Gaji karyawan', $expense->description);
        $this->assertSame(2000000, $expense->amount);
        $this->assertSame('qris', $expense->payment_method);
        $this->assertNull($expense->note);

        $this->actingAs($admin)->delete(route('expenses.destroy', $expense))
            ->assertRedirect(route('expenses.index'))->assertSessionHas('success');

        $this->assertSame(0, Expense::count());
    }

    public function test_expense_validation_rejects_invalid_payload(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('expenses.store'), [
            'date' => 'bukan-tanggal',
            'category' => 'tidak-ada',
            'description' => '',
            'amount' => 0,
        ])->assertSessionHasErrors(['date', 'category', 'description', 'amount']);

        $this->actingAs($admin)->post(route('expenses.store'), [
            'date' => '2026-12-10',
            'category' => 'listrik',
            'description' => 'Listrik',
            'amount' => -500,
        ])->assertSessionHasErrors('amount');

        $this->actingAs($admin)->post(route('expenses.store'), [
            'date' => '2026-12-10',
            'category' => 'listrik',
            'description' => 'Listrik',
            'amount' => 500,
            'payment_method' => 'bitcoin',
        ])->assertSessionHasErrors('payment_method');

        $this->assertSame(0, Expense::count());
    }

    public function test_index_filters_by_search_category_and_date_and_summarizes(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Kasir A']);

        $this->makeExpense(['date' => '2026-12-05', 'category' => 'listrik', 'description' => 'Tagihan listrik', 'amount' => 300000, 'user_id' => $kasir->id]);
        $this->makeExpense(['date' => '2026-12-12', 'category' => 'gaji', 'description' => 'Gaji kasir', 'amount' => 1200000, 'payment_method' => 'transfer']);
        $this->makeExpense(['date' => '2026-11-20', 'category' => 'listrik', 'description' => 'Listrik November', 'amount' => 280000]);

        $this->actingAs($admin)->get(route('expenses.index'))->assertOk()
            ->assertSee('Tagihan listrik')
            ->assertSee('Gaji kasir')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 3
                && $summary['total'] === 1780000
                && $summary['cash'] === 580000
                && $summary['non_cash'] === 1200000);

        $this->actingAs($admin)->get(route('expenses.index', ['method' => 'transfer']))->assertOk()
            ->assertSee('Gaji kasir')
            ->assertDontSee('Tagihan listrik')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 1 && $summary['total'] === 1200000);

        $this->actingAs($admin)->get(route('expenses.index', ['q' => 'listrik']))->assertOk()
            ->assertSee('Tagihan listrik')
            ->assertDontSee('Gaji kasir');

        $this->actingAs($admin)->get(route('expenses.index', ['category' => 'gaji']))->assertOk()
            ->assertSee('Gaji kasir')
            ->assertDontSee('Tagihan listrik');

        $this->actingAs($admin)->get(route('expenses.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk()
            ->assertSee('Tagihan listrik')
            ->assertDontSee('Listrik November')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 2 && $summary['total'] === 1500000);

        // Tanggal terbalik otomatis ditukar.
        $this->actingAs($admin)->get(route('expenses.index', ['from' => '2026-12-31', 'to' => '2026-12-01']))->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 2 && $summary['total'] === 1500000);
    }

    public function test_sales_report_includes_expenses_and_net_profit(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = Product::create([
            'sku' => 'SKU-EXP', 'name' => 'Kopi', 'price' => 20000, 'cost' => 8000, 'stock' => 10,
        ]);

        // Omzet 40.000 (2 x 20.000), modal 16.000, laba kotor 24.000.
        $transaction = Transaction::create([
            'receipt_no' => 'TRX-EXP-0001',
            'user_id' => $kasir->id,
            'subtotal' => 40000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 40000,
            'cash' => 40000,
            'change' => 0,
            'payment_method' => 'cash',
        ]);
        $transaction->created_at = '2026-12-10 10:00:00';
        $transaction->save();
        $transaction->items()->create([
            'product_id' => $product->id, 'product_name' => 'Kopi', 'price' => 20000, 'cost' => 8000, 'qty' => 2, 'subtotal' => 40000,
        ]);
        $transaction->payments()->create(['method' => 'cash', 'amount' => 40000]);

        $this->makeExpense(['date' => '2026-12-10', 'category' => 'listrik', 'amount' => 5000]);
        $this->makeExpense(['date' => '2026-12-11', 'category' => 'gaji', 'amount' => 7000]);
        // Di luar periode, tidak dihitung.
        $this->makeExpense(['date' => '2026-11-01', 'category' => 'sewa', 'amount' => 999999]);

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->assertOk()
            ->assertSee('Laba bersih')
            ->assertSee('Beban operasional')
            ->assertViewHas('summary', function (array $summary) {
                return $summary['profit'] === 24000
                    && $summary['expenses'] === 12000
                    && $summary['net_profit'] === 12000;
            })
            ->assertViewHas('expensesByCategory', function ($rows) {
                $totals = $rows->pluck('total', 'category');

                return (int) $totals['gaji'] === 7000
                    && (int) $totals['listrik'] === 5000
                    && $rows->count() === 2;
            });
    }

    public function test_cash_flow_report_subtracts_expenses(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = Product::create([
            'sku' => 'SKU-CF2', 'name' => 'Kopi', 'price' => 20000, 'cost' => 8000, 'stock' => 10,
        ]);

        // Total 40.000; tunai 50.000, kembalian 10.000 -> kas masuk tunai 40.000.
        $transaction = Transaction::create([
            'receipt_no' => 'TRX-CF2-0001',
            'user_id' => $kasir->id,
            'subtotal' => 40000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 40000,
            'cash' => 50000,
            'change' => 10000,
            'payment_method' => 'cash',
        ]);
        $transaction->created_at = '2026-12-10 10:00:00';
        $transaction->save();
        $transaction->items()->create([
            'product_id' => $product->id, 'product_name' => 'Kopi', 'price' => 20000, 'cost' => 8000, 'qty' => 2, 'subtotal' => 40000,
        ]);
        $transaction->payments()->create(['method' => 'cash', 'amount' => 50000]);

        $this->makeExpense(['date' => '2026-12-10', 'category' => 'listrik', 'amount' => 12000, 'payment_method' => 'cash']);
        $this->makeExpense(['date' => '2026-12-10', 'category' => 'bahan', 'amount' => 8000, 'payment_method' => 'transfer']);

        $this->actingAs($admin)->get(route('reports.cash-flow', [
            'from' => '2026-12-10',
            'to' => '2026-12-10',
        ]))->assertOk()
            ->assertSee('Beban operasional')
            ->assertViewHas('summary', function (array $summary) {
                return $summary['cash_in'] === 40000
                    && $summary['expenses'] === 20000
                    && $summary['cash_expenses'] === 12000
                    && $summary['non_cash_expenses'] === 8000
                    && $summary['net'] === 40000
                    && $summary['net_after_expenses'] === 20000;
            })
            ->assertViewHas('daily', function (array $daily) {
                return $daily[0]['expenses'] === 20000
                    && $daily[0]['cash_expenses'] === 12000
                    && $daily[0]['non_cash_expenses'] === 8000
                    && $daily[0]['net_after_expenses'] === 20000;
            })
            ->assertViewHas('byCategory', fn ($rows) => $rows->count() === 2
                && (int) $rows->pluck('total', 'category')['listrik'] === 12000
                && (int) $rows->pluck('total', 'category')['bahan'] === 8000);
    }

    public function test_cash_closing_subtracts_only_cash_expenses(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = Product::create([
            'sku' => 'SKU-CLOSE-EXP', 'name' => 'Kopi', 'price' => 40000, 'cost' => 15000, 'stock' => 10,
        ]);

        $transaction = Transaction::create([
            'receipt_no' => 'TRX-CLOSE-EXP-0001',
            'user_id' => $kasir->id,
            'subtotal' => 40000,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => 40000,
            'cash' => 40000,
            'change' => 0,
            'payment_method' => 'cash',
        ]);
        $transaction->created_at = '2026-12-10 10:00:00';
        $transaction->save();
        $transaction->items()->create([
            'product_id' => $product->id, 'product_name' => 'Kopi', 'price' => 40000, 'cost' => 15000, 'qty' => 1, 'subtotal' => 40000,
        ]);
        $transaction->payments()->create(['method' => 'cash', 'amount' => 40000]);

        $this->makeExpense(['date' => '2026-12-10', 'category' => 'listrik', 'amount' => 5000, 'payment_method' => 'cash']);
        $this->makeExpense(['date' => '2026-12-10', 'category' => 'bahan', 'amount' => 7000, 'payment_method' => 'transfer']);

        $this->actingAs($admin)->get(route('cash-closings.index', ['date' => '2026-12-10']))->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['cash_sales'] === 40000
                && $summary['cash_expenses'] === 5000);

        $this->actingAs($admin)->post(route('cash-closings.store'), [
            'date' => '2026-12-10',
            'opening_cash' => 100000,
            'counted_cash' => 135000,
        ])->assertRedirect(route('cash-closings.index', ['date' => '2026-12-10']))
            ->assertSessionHas('success');

        $closing = CashClosing::firstOrFail();
        $this->assertSame(5000, $closing->cash_expenses);
        $this->assertSame(135000, $closing->expected_cash);
        $this->assertSame(0, $closing->difference);
    }
}
