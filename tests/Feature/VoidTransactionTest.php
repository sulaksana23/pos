<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VoidTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function makeSale(User $user, Product $product, int $qty = 2, array $attributes = []): Transaction
    {
        $subtotal = $product->price * $qty;

        $transaction = Transaction::create(array_merge([
            'receipt_no' => 'TRX-20261217-0001',
            'user_id' => $user->id,
            'subtotal' => $subtotal,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $subtotal,
            'cash' => $subtotal,
            'change' => 0,
            'payment_method' => 'cash',
            'status' => Transaction::STATUS_COMPLETED,
        ], $attributes));

        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'cost' => $product->cost,
            'qty' => $qty,
            'subtotal' => $subtotal,
        ]);

        $product->decrement('stock', $qty);

        return $transaction;
    }

    private function makeProduct(int $stock = 10): Product
    {
        return Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => $stock,
            'stock_alert' => 3,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_void_transaction_and_stock_is_restored(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);

        $this->assertSame(8, $product->fresh()->stock);

        $this->actingAs($admin)->post(route('transactions.void', $transaction), [
            'reason' => 'Salah input item',
        ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success');

        $transaction->refresh();
        $this->assertTrue($transaction->isVoided());
        $this->assertSame('Salah input item', $transaction->void_reason);
        $this->assertSame($admin->id, $transaction->voided_by);
        $this->assertNotNull($transaction->voided_at);
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_voiding_twice_does_not_restore_stock_twice(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);

        $this->actingAs($admin)->post(route('transactions.void', $transaction), ['reason' => 'Pertama'])
            ->assertSessionHas('success');

        $this->actingAs($admin)->post(route('transactions.void', $transaction), ['reason' => 'Kedua'])
            ->assertSessionHas('error');

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertSame('Pertama', $transaction->fresh()->void_reason);
    }

    public function test_kasir_cannot_void_transaction(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);

        $this->actingAs($kasir)->post(route('transactions.void', $transaction), [
            'reason' => 'Coba batalkan',
        ])->assertForbidden();

        $transaction->refresh();
        $this->assertFalse($transaction->isVoided());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_void_requires_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);

        $this->actingAs($admin)->post(route('transactions.void', $transaction), [])
            ->assertSessionHasErrors('reason');

        $this->assertFalse($transaction->fresh()->isVoided());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_voided_transaction_is_hidden_from_revenue_reports_and_dashboard(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();
            $product = $this->makeProduct(10);

            $completed = $this->makeSale($kasir, $product, 2, ['receipt_no' => 'TRX-A-0001']);
            $voided = $this->makeSale($kasir, $product, 1, ['receipt_no' => 'TRX-B-0001']);

            $this->actingAs($admin)->post(route('transactions.void', $voided), ['reason' => 'Batal']);

            $this->actingAs($admin)->get(route('reports.index', [
                'from' => '2026-12-01',
                'to' => '2026-12-31',
            ]))->assertOk()->assertViewHas('summary', fn (array $summary) => $summary['revenue'] === 36000
                && $summary['count'] === 1
                && $summary['items_sold'] === 2);

            $this->actingAs($admin)->get(route('dashboard'))->assertOk()
                ->assertViewHas('stats', fn (array $stats) => $stats[0]['value'] === 'Rp 36.000');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_transaction_list_filters_voided_and_excludes_them_from_summary_revenue(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);

        $this->makeSale($kasir, $product, 2, ['receipt_no' => 'TRX-OK-0001']);
        $voided = $this->makeSale($kasir, $product, 1, ['receipt_no' => 'TRX-VOID-0001']);

        $this->actingAs($admin)->post(route('transactions.void', $voided), ['reason' => 'Batal']);

        $this->actingAs($admin)->get(route('transactions.index', ['status' => 'voided']))
            ->assertOk()
            ->assertSee('TRX-VOID-0001')
            ->assertDontSee('TRX-OK-0001')
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 1
                && $summary['void_count'] === 1
                && $summary['total'] === 0);

        $this->actingAs($admin)->get(route('transactions.index'))
            ->assertOk()
            ->assertViewHas('summary', fn (array $summary) => $summary['count'] === 2
                && $summary['void_count'] === 1
                && $summary['total'] === 36000);
    }

    public function test_voided_receipt_and_detail_show_cancellation_info(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 1, ['receipt_no' => 'TRX-V-0001']);

        $this->actingAs($admin)->post(route('transactions.void', $transaction), ['reason' => 'Pelanggan batal']);

        $this->actingAs($admin)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Transaksi dibatalkan')
            ->assertSee('Pelanggan batal');

        $this->actingAs($admin)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('DIBATALKAN')
            ->assertSee('Pelanggan batal');
    }
}
