<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ReturnTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array|int $attributes = []): Product
    {
        if (is_int($attributes)) {
            $attributes = ['stock' => $attributes];
        }

        return Product::create(array_merge([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ], $attributes));
    }

    private function makeSale(User $user, Product $product, int $qty = 2, array $transactionAttributes = [], array $itemAttributes = []): Transaction
    {
        $lineSubtotal = $product->price * $qty;

        $transaction = Transaction::create(array_merge([
            'receipt_no' => 'TRX-20261217-0001',
            'user_id' => $user->id,
            'subtotal' => $lineSubtotal,
            'discount' => 0,
            'tax_rate' => 0,
            'tax' => 0,
            'total' => $lineSubtotal,
            'cash' => $lineSubtotal,
            'change' => 0,
            'payment_method' => 'cash',
            'status' => Transaction::STATUS_COMPLETED,
        ], $transactionAttributes));

        $transaction->items()->create(array_merge([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'price' => $product->price,
            'cost' => $product->cost,
            'qty' => $qty,
            'subtotal' => $lineSubtotal,
        ], $itemAttributes));

        $product->decrement('stock', $qty);

        return $transaction;
    }

    public function test_admin_can_return_partial_quantity_and_stock_is_restored(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);
        $item = $transaction->items()->firstOrFail();

        $this->assertSame(8, $product->fresh()->stock);

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Satu gelas tumpah',
            'items' => [$item->id => 1],
        ])->assertRedirect(route('transactions.show', $transaction))
            ->assertSessionHas('success');

        $this->assertSame(9, $product->fresh()->stock);
        $this->assertSame(1, TransactionReturn::count());

        $return = TransactionReturn::with('items')->firstOrFail();
        $this->assertSame(18000, $return->refund_total);
        $this->assertSame(18000, $return->gross_amount);
        $this->assertSame(9000, $return->cost_total);
        $this->assertSame('Satu gelas tumpah', $return->reason);
        $this->assertSame($admin->id, $return->user_id);
        $this->assertSame(1, $return->items->first()->qty);

        $this->actingAs($admin)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Retur sebagian')
            ->assertSee('Satu gelas tumpah')
            ->assertSee('Sudah diretur');
    }

    public function test_cannot_return_more_than_remaining_quantity(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);
        $item = $transaction->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur pertama',
            'items' => [$item->id => 2],
        ])->assertSessionHas('success');

        $this->assertSame(10, $product->fresh()->stock);

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur berlebih',
            'items' => [$item->id => 1],
        ])->assertSessionHasErrors('items');

        $this->assertSame(1, TransactionReturn::count());
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_return_requires_at_least_one_item_and_reason(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);
        $item = $transaction->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => '',
            'items' => [$item->id => 1],
        ])->assertSessionHasErrors('reason');

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Tidak ada qty',
            'items' => [$item->id => 0],
        ])->assertSessionHasErrors('items');

        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_partial_returns_allocate_discount_and_tax_and_full_return_refunds_exact_total(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(['price' => 25000, 'cost' => 10000, 'stock' => 10]);

        // Subtotal 50.000, diskon 5.000, PPN 10% dari 45.000 = 4.500, total 49.500.
        $transaction = $this->makeSale($kasir, $product, 2, [
            'subtotal' => 50000,
            'discount' => 5000,
            'tax_rate' => 10,
            'tax' => 4500,
            'total' => 49500,
            'cash' => 50000,
            'change' => 500,
        ], [
            'price' => 25000,
            'cost' => 10000,
            'subtotal' => 50000,
        ]);
        $item = $transaction->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur sebagian',
            'items' => [$item->id => 1],
        ])->assertSessionHas('success');

        $first = TransactionReturn::firstOrFail();
        // Proporsi 1/2: diskon 2.500, PPN 2.250, refund 24.750.
        $this->assertSame(25000, $first->gross_amount);
        $this->assertSame(2500, $first->discount_share);
        $this->assertSame(2250, $first->tax_share);
        $this->assertSame(24750, $first->refund_total);
        $this->assertSame(10000, $first->cost_total);

        $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Retur sisa',
            'items' => [$item->id => 1],
        ])->assertSessionHas('success');

        $returns = TransactionReturn::orderBy('id')->get();
        $this->assertCount(2, $returns);
        $this->assertSame(49500, (int) $returns->sum('refund_total'));
        $this->assertSame(5000, (int) $returns->sum('discount_share'));
        $this->assertSame(4500, (int) $returns->sum('tax_share'));
        $this->assertSame(50000, (int) $returns->sum('gross_amount'));
        $this->assertSame(10, $product->fresh()->stock);
    }

    public function test_kasir_cannot_return_items(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);
        $transaction = $this->makeSale($kasir, $product, 2);
        $item = $transaction->items()->firstOrFail();

        $this->actingAs($kasir)->post(route('transactions.returns.store', $transaction), [
            'reason' => 'Coba retur',
            'items' => [$item->id => 1],
        ])->assertForbidden();

        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame(8, $product->fresh()->stock);
    }

    public function test_voided_transaction_cannot_be_returned_and_transaction_with_returns_cannot_be_voided(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct(10);

        $first = $this->makeSale($kasir, $product, 2, ['receipt_no' => 'TRX-A-0001']);
        $second = $this->makeSale($kasir, $product, 1, ['receipt_no' => 'TRX-B-0001']);
        $firstItem = $first->items()->firstOrFail();
        $secondItem = $second->items()->firstOrFail();

        // Retur dulu, lalu void harus ditolak.
        $this->actingAs($admin)->post(route('transactions.returns.store', $first), [
            'reason' => 'Retur',
            'items' => [$firstItem->id => 1],
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('transactions.void', $first), ['reason' => 'Batal'])
            ->assertSessionHas('error');

        $this->assertFalse($first->fresh()->isVoided());

        // Void dulu, lalu retur harus ditolak.
        $this->actingAs($admin)->post(route('transactions.void', $second), ['reason' => 'Batal'])
            ->assertSessionHas('success');

        $stockAfterVoid = $product->fresh()->stock;

        $this->actingAs($admin)->post(route('transactions.returns.store', $second), [
            'reason' => 'Retur',
            'items' => [$secondItem->id => 1],
        ])->assertSessionHas('error');

        $this->assertSame($stockAfterVoid, $product->fresh()->stock);
        $this->assertSame(1, TransactionReturn::count());
    }

    public function test_reports_and_dashboard_subtract_returns(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');

        try {
            $admin = User::factory()->admin()->create();
            $kasir = User::factory()->create();
            $product = $this->makeProduct(10);

            $transaction = $this->makeSale($kasir, $product, 2);
            $transaction->created_at = Carbon::parse('2026-12-17 09:00:00');
            $transaction->save();
            $item = $transaction->items()->firstOrFail();

            $this->actingAs($admin)->post(route('transactions.returns.store', $transaction), [
                'reason' => 'Satu dikembalikan',
                'items' => [$item->id => 1],
            ])->assertSessionHas('success');

            $this->actingAs($admin)->get(route('reports.index', [
                'from' => '2026-12-01',
                'to' => '2026-12-31',
            ]))->assertOk()->assertViewHas('summary', function (array $summary) {
                // Omzet 36.000 - retur 18.000 = 18.000; laba 18.000 - modal 9.000 = 9.000.
                return $summary['revenue'] === 18000
                    && $summary['gross'] === 18000
                    && $summary['returns'] === 18000
                    && $summary['returns_count'] === 1
                    && $summary['items_sold'] === 1
                    && $summary['cost'] === 9000
                    && $summary['profit'] === 9000;
            });

            $this->actingAs($admin)->get(route('dashboard'))->assertOk()
                ->assertViewHas('stats', fn (array $stats) => $stats[0]['value'] === 'Rp 18.000'
                    && $stats[2]['value'] === '1');

            $this->actingAs($admin)->get(route('transactions.receipt', $transaction))
                ->assertOk()
                ->assertSee('Retur')
                ->assertSee('18.000');
        } finally {
            Carbon::setTestNow();
        }
    }
}
