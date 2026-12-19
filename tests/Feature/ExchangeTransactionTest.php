<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\TransactionReturn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExchangeTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'category' => 'Minuman',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ], $attributes));
    }

    /**
     * @return array{0: Transaction, 1: Product, 2: Product}
     */
    private function makeSaleWithReplacement(): array
    {
        $kasir = User::factory()->create();
        $kopi = $this->makeProduct();
        $teh = $this->makeProduct(['sku' => 'TH-001', 'name' => 'Teh Manis', 'price' => 20000, 'cost' => 10000, 'stock' => 5]);

        $this->actingAs($kasir)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $kopi->id, 'qty' => 2]],
            'cash' => 50000,
        ])->assertOk();

        return [Transaction::firstOrFail(), $kopi, $teh];
    }

    public function test_admin_can_exchange_items_and_both_return_and_new_sale_are_recorded(): void
    {
        $admin = User::factory()->admin()->create();
        [$original, $kopi, $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar varian',
            'items' => [$item->id => 1],
            'replacement' => [
                ['product_id' => $teh->id, 'qty' => 1],
            ],
            'payment_method' => 'cash',
            'cash' => 25000,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame(9, $kopi->fresh()->stock);
        $this->assertSame(4, $teh->fresh()->stock);
        $this->assertSame(1, TransactionReturn::count());

        $return = TransactionReturn::with('items')->firstOrFail();
        $this->assertSame($original->id, $return->transaction_id);
        $this->assertSame(18000, $return->refund_total);
        $this->assertSame('Tukar varian', $return->reason);

        $this->assertSame(2, Transaction::count());
        $exchange = Transaction::where('exchange_of_transaction_id', $original->id)->firstOrFail();
        $this->assertSame('Teh Manis', $exchange->items()->firstOrFail()->product_name);
        $this->assertSame(20000, $exchange->subtotal);
        $this->assertSame(20000, $exchange->total);
        $this->assertSame(25000, $exchange->cash);
        $this->assertSame(5000, $exchange->change);
        $this->assertSame('cash', $exchange->payment_method);
        $this->assertSame($admin->id, $exchange->user_id);

        $this->actingAs($admin)->get(route('transactions.show', $original))
            ->assertOk()
            ->assertSee('Sudah ditukar ke')
            ->assertSee($exchange->receipt_no);

        $this->actingAs($admin)->get(route('transactions.show', $exchange))
            ->assertOk()
            ->assertSee('Transaksi tukar barang')
            ->assertSee($original->receipt_no);

        $this->actingAs($admin)->get(route('transactions.receipt', $exchange))
            ->assertOk()
            ->assertSee('Tukar dari')
            ->assertSee($original->receipt_no);
    }

    public function test_exchange_with_non_cash_payment_stores_exact_amount(): void
    {
        $admin = User::factory()->admin()->create();
        [$original, , $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 2]],
            'payment_method' => 'qris',
        ])->assertSessionHasNoErrors();

        $exchange = Transaction::where('exchange_of_transaction_id', $original->id)->firstOrFail();
        $this->assertSame('qris', $exchange->payment_method);
        $this->assertSame(40000, $exchange->total);
        $this->assertSame(40000, $exchange->cash);
        $this->assertSame(0, $exchange->change);
        $this->assertDatabaseHas('transaction_payments', [
            'transaction_id' => $exchange->id,
            'method' => 'qris',
            'amount' => 40000,
        ]);
        $this->assertSame(3, $teh->fresh()->stock);
    }

    public function test_exchange_validation_rejects_missing_items_replacement_and_short_cash(): void
    {
        $admin = User::factory()->admin()->create();
        [$original, $kopi, $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 0],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertSessionHasErrors('items');

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertSessionHasErrors('replacement');

        // Uang tunai 19.000 kurang dari total pengganti 20.000.
        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 19000,
        ])->assertSessionHasErrors('exchange');

        // Qty tukar melebihi sisa yang bisa diretur.
        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 3],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertSessionHasErrors('items');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame(8, $kopi->fresh()->stock);
        $this->assertSame(5, $teh->fresh()->stock);
    }

    public function test_kasir_cannot_exchange_items(): void
    {
        $kasir = User::factory()->create();
        [$original, $kopi, $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        $this->actingAs($kasir)->post(route('transactions.exchange', $original), [
            'reason' => 'Coba tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertForbidden();

        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame(8, $kopi->fresh()->stock);
        $this->assertSame(5, $teh->fresh()->stock);
    }

    public function test_voided_transaction_cannot_be_exchanged(): void
    {
        $admin = User::factory()->admin()->create();
        [$original, $kopi, $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        $this->actingAs($admin)->post(route('transactions.void', $original), ['reason' => 'Salah input'])
            ->assertSessionHas('success');

        $stockAfterVoid = $kopi->fresh()->stock;

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertSessionHasErrors('items');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame($stockAfterVoid, $kopi->fresh()->stock);
        $this->assertSame(5, $teh->fresh()->stock);
    }

    public function test_exchange_rejects_inactive_or_insufficient_replacement_stock(): void
    {
        $admin = User::factory()->admin()->create();
        [$original, $kopi, $teh] = $this->makeSaleWithReplacement();
        $item = $original->items()->firstOrFail();

        // Stok pengganti 5, minta 6.
        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 6]],
            'payment_method' => 'cash',
            'cash' => 200000,
        ])->assertSessionHasErrors('exchange');

        $teh->update(['is_active' => false]);

        $this->actingAs($admin)->post(route('transactions.exchange', $original), [
            'reason' => 'Tukar',
            'items' => [$item->id => 1],
            'replacement' => [['product_id' => $teh->id, 'qty' => 1]],
            'payment_method' => 'cash',
            'cash' => 20000,
        ])->assertSessionHasErrors('exchange');

        $this->assertSame(1, Transaction::count());
        $this->assertSame(0, TransactionReturn::count());
        $this->assertSame(8, $kopi->fresh()->stock);
        $this->assertSame(5, $teh->fresh()->stock);
    }
}
