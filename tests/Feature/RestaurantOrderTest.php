<?php

namespace Tests\Feature;

use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RestaurantOrderTest extends TestCase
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

    public function test_kasir_saves_dine_in_order_with_table_customer_and_item_notes(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 1, 'note' => 'Tanpa es'],
                ['product_id' => $product->id, 'qty' => 1, 'note' => null],
            ],
            'cash' => 50000,
            'order_type' => 'dine_in',
            'table_number' => '5',
            'customer_name' => 'Budi',
            'order_note' => 'Cepat ya',
        ]);

        $response->assertOk()
            ->assertJsonPath('order_type', 'dine_in')
            ->assertJsonPath('order_label', 'Dine-in · Meja 5 · Budi')
            ->assertJsonPath('table_number', '5')
            ->assertJsonPath('order_note', 'Cepat ya')
            ->assertJsonPath('items.0.note', 'Tanpa es')
            ->assertJsonPath('items.1.note', null);

        $transaction = Transaction::firstOrFail();
        $this->assertSame('dine_in', $transaction->order_type);
        $this->assertSame('5', $transaction->table_number);
        $this->assertSame('Budi', $transaction->customer_name);
        $this->assertSame('Cepat ya', $transaction->order_note);
        $this->assertSame('Dine-in · Meja 5 · Budi', $transaction->orderLabel());
        $this->assertSame(2, $transaction->items()->count());
        $this->assertDatabaseHas('transaction_items', ['product_id' => $product->id, 'note' => 'Tanpa es']);
        $this->assertSame(8, $product->fresh()->stock);

        $this->actingAs($user)->get(route('transactions.receipt', $transaction))
            ->assertOk()
            ->assertSee('Dine-in · Meja 5 · Budi')
            ->assertSee('Cepat ya')
            ->assertSee('Catatan: Tanpa es');

        $this->actingAs($user)->get(route('transactions.show', $transaction))
            ->assertOk()
            ->assertSee('Dine-in · Meja 5 · Budi')
            ->assertSee('Cepat ya')
            ->assertSee('Catatan: Tanpa es');
    }

    public function test_takeaway_and_delivery_orders_have_their_own_labels(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'takeaway',
        ])->assertOk()->assertJsonPath('order_label', 'Takeaway');

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'delivery',
            'customer_name' => 'Sari',
        ])->assertOk()->assertJsonPath('order_label', 'Delivery · Sari');

        // Tanpa field order, default-nya dine-in.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
        ])->assertOk()->assertJsonPath('order_label', 'Dine-in');

        $this->assertSame(3, Transaction::count());
    }

    public function test_invalid_order_type_is_rejected(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'drive_thru',
        ])->assertStatus(422)->assertJsonValidationErrors('order_type');

        $this->assertSame(0, Transaction::count());
    }

    public function test_stock_is_checked_across_lines_with_same_product(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct(['stock' => 3]);

        // Dua baris produk sama (catatan berbeda) total qty 4 > stok 3.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa es'],
                ['product_id' => $product->id, 'qty' => 2, 'note' => 'Extra shot'],
            ],
            'cash' => 100000,
        ])->assertStatus(422);

        $this->assertSame(0, Transaction::count());
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_open_bill_can_be_saved_loaded_and_paid(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $response = $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '7',
            'customer_name' => 'Ayu',
            'note' => 'Satu tanpa gula',
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'discount' => 1000, 'note' => 'Tanpa gula'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('open_bill.label', 'Dine-in · Meja 7 · Ayu')
            ->assertJsonPath('open_bill.items_count', 2)
            ->assertJsonPath('open_bill.total', 35000)
            ->assertJsonPath('open_bill.items.0.note', 'Tanpa gula');

        $bill = OpenBill::with('items')->firstOrFail();
        $this->assertStringStartsWith('OB-'.today()->format('Ymd').'-', $bill->code);
        $this->assertSame($user->id, $bill->user_id);
        $this->assertSame(1, $bill->items()->count());
        $this->assertSame('Tanpa gula', $bill->items->first()->note);
        $this->assertSame('Minuman', $bill->items->first()->product_category);
        // Stok belum berkurang karena pesanan belum dibayar.
        $this->assertSame(10, $product->fresh()->stock);

        $this->actingAs($user)->get(route('kasir'))
            ->assertOk()
            ->assertSee($bill->code);

        // Lunasi pesanan terbuka.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'discount' => 1000, 'note' => 'Tanpa gula']],
            'payments' => [['method' => 'cash', 'amount' => 50000]],
            'order_type' => 'dine_in',
            'table_number' => '7',
            'customer_name' => 'Ayu',
            'order_note' => 'Satu tanpa gula',
            'open_bill_id' => $bill->id,
        ])->assertOk()->assertJsonPath('total', 35000);

        $this->assertSame(0, OpenBill::count());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame('Meja 7', 'Meja '.Transaction::firstOrFail()->table_number);
    }

    public function test_updating_an_open_bill_replaces_its_items(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $billId = $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '3',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->json('open_bill.id');

        $response = $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'open_bill_id' => $billId,
            'order_type' => 'takeaway',
            'items' => [['product_id' => $product->id, 'qty' => 3, 'note' => 'Panas']],
        ]);

        $response->assertOk()
            ->assertJsonPath('open_bill.id', $billId)
            ->assertJsonPath('open_bill.label', 'Takeaway')
            ->assertJsonPath('open_bill.items_count', 3)
            ->assertJsonPath('open_bill.total', 54000);

        $this->assertSame(1, OpenBill::count());
        $bill = OpenBill::with('items')->firstOrFail();
        $this->assertSame('takeaway', $bill->order_type);
        $this->assertNull($bill->table_number);
        $this->assertSame(1, $bill->items()->count());
        $this->assertSame(3, $bill->items->first()->qty);
    }

    public function test_open_bill_can_be_deleted_and_rejects_oversized_discount(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '2',
            'items' => [['product_id' => $product->id, 'qty' => 1, 'discount' => 50000]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.discount');

        $billId = $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '2',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->json('open_bill.id');

        $this->actingAs($user)->deleteJson(route('kasir.open-bills.destroy', $billId))
            ->assertOk()
            ->assertJsonPath('deleted', true);

        $this->assertSame(0, OpenBill::count());
    }

    public function test_report_breaks_down_sales_by_order_type(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        foreach ([['dine_in', '5', 36000], ['dine_in', '8', 18000], ['takeaway', null, 18000]] as $index => [$type, $table, $total]) {
            $transaction = Transaction::create([
                'receipt_no' => 'TRX-OT-000'.($index + 1),
                'user_id' => $kasir->id,
                'subtotal' => $total,
                'discount' => 0,
                'tax_rate' => 0,
                'tax' => 0,
                'total' => $total,
                'cash' => $total,
                'change' => 0,
                'order_type' => $type,
                'table_number' => $table,
            ]);
            $transaction->created_at = Carbon::parse('2026-12-10 10:00:00');
            $transaction->save();
            $transaction->items()->create([
                'product_id' => $product->id, 'product_name' => 'Kopi Susu', 'price' => 18000, 'cost' => 9000,
                'qty' => intdiv($total, 18000), 'subtotal' => $total,
            ]);
        }

        $this->actingAs($admin)->get(route('reports.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))->assertOk()
            ->assertSee('Tipe pesanan')
            ->assertViewHas('byOrderType', function ($rows) {
                $byType = $rows->pluck('total', 'order_type');

                return $rows->count() === 2
                    && (int) $byType['dine_in'] === 54000
                    && (int) $byType['takeaway'] === 18000
                    && (int) $rows->firstWhere('order_type', 'dine_in')->trx_count === 2;
            });
    }
}
