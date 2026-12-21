<?php

namespace Tests\Feature;

use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenBillMergeSplitTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(string $sku, string $name, int $price): Product
    {
        return Product::create([
            'sku' => $sku,
            'name' => $name,
            'category' => 'Makanan',
            'price' => $price,
            'cost' => (int) ($price / 2),
            'stock' => 10,
            'stock_alert' => 2,
            'is_active' => true,
        ]);
    }

    private function saveBill(User $user, array $payload): array
    {
        return $this->actingAs($user)->postJson(route('kasir.open-bills.store'), array_merge([
            'order_type' => 'dine_in',
            'table_number' => '5',
            'customer_name' => 'Budi',
            'note' => 'Cepat ya',
        ], $payload))->assertOk()->json('open_bill');
    }

    public function test_merge_combines_matching_items_and_moves_other_items(): void
    {
        $user = User::factory()->create();
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $roti = $this->makeProduct('RT-001', 'Roti Bakar', 12000);

        $target = $this->saveBill($user, [
            'table_number' => '5',
            'customer_name' => 'Budi',
            'items' => [
                ['product_id' => $kopi->id, 'qty' => 1, 'discount' => 1000, 'note' => 'Tanpa es'],
                ['product_id' => $roti->id, 'qty' => 1, 'discount' => 0],
            ],
        ]);

        $source = $this->saveBill($user, [
            'table_number' => '9',
            'customer_name' => 'Sari',
            'items' => [
                ['product_id' => $kopi->id, 'qty' => 2, 'discount' => 1000, 'note' => 'Tanpa es'],
                ['product_id' => $roti->id, 'qty' => 1, 'discount' => 500],
            ],
        ]);

        // Tiket dapur pesanan tujuan sedang dimasak.
        $targetTicket = KitchenTicket::where('open_bill_id', $target['id'])->firstOrFail();
        $targetTicket->transitionTo(KitchenTicket::STATUS_COOKING);

        // Argumen rute adalah pesanan tujuan (yang dipertahankan);
        // source_bill_id adalah pesanan yang digabung lalu dihapus.
        $response = $this->actingAs($user)->postJson(
            route('kasir.open-bills.merge', $target['id']),
            ['source_bill_id' => $source['id']],
        );

        $response->assertOk();

        $this->assertSame(0, OpenBill::whereKey($source['id'])->count());
        $this->assertSame(1, OpenBill::count());

        $merged = OpenBill::with('items')->firstOrFail();
        $this->assertSame($target['id'], $merged->id);
        $this->assertSame('Dine-in · Meja 5 · Budi', $merged->label());
        $this->assertSame(5, $merged->itemsCount());
        $this->assertSame(75500, $merged->total());
        $this->assertSame(3, $merged->items()->count());

        // Baris kopi sama (produk, harga, diskon, catatan) digabung qty & diskonnya.
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $merged->id,
            'product_id' => $kopi->id,
            'qty' => 3,
            'discount' => 2000,
            'note' => 'Tanpa es',
        ]);

        // Dua baris roti dengan diskon berbeda tetap terpisah.
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $merged->id,
            'product_id' => $roti->id,
            'qty' => 1,
            'discount' => 0,
        ]);
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $merged->id,
            'product_id' => $roti->id,
            'qty' => 1,
            'discount' => 500,
        ]);

        // Tiket dapur pesanan sumber dihapus, tiket tujuan diperbarui dan kembali antri.
        $this->assertSame(1, KitchenTicket::count());
        $targetTicket->refresh();
        $this->assertSame(KitchenTicket::STATUS_PENDING, $targetTicket->status);
        $this->assertSame(3, $targetTicket->items()->count());
        $this->assertDatabaseHas('kitchen_ticket_items', [
            'kitchen_ticket_id' => $targetTicket->id,
            'product_id' => $kopi->id,
            'qty' => 3,
        ]);

        // Meja 9 yang ditinggalkan pesanan sumber sudah kosong dan bisa dipakai lagi.
        $this->saveBill($user, [
            'table_number' => '9',
            'customer_name' => 'Baru',
            'items' => [['product_id' => $roti->id, 'qty' => 1]],
        ]);
        $this->assertSame(2, OpenBill::count());
    }

    public function test_merge_rejects_self_and_unknown_source(): void
    {
        $user = User::factory()->create();
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $bill = $this->saveBill($user, [
            'items' => [['product_id' => $kopi->id, 'qty' => 1]],
        ]);

        $this->actingAs($user)->postJson(
            route('kasir.open-bills.merge', $bill['id']),
            ['source_bill_id' => $bill['id']],
        )->assertStatus(422)->assertJsonValidationErrors('source_bill_id');

        $this->actingAs($user)->postJson(
            route('kasir.open-bills.merge', $bill['id']),
            ['source_bill_id' => 99999],
        )->assertStatus(422)->assertJsonValidationErrors('source_bill_id');

        $this->assertSame(1, OpenBill::count());
        $this->assertSame(1, OpenBill::firstOrFail()->items()->count());
    }

    public function test_split_moves_partial_and_full_items_to_a_new_bill_with_prorated_discount(): void
    {
        $user = User::factory()->create();
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $roti = $this->makeProduct('RT-001', 'Roti Bakar', 12000);

        $bill = $this->saveBill($user, [
            'items' => [
                ['product_id' => $kopi->id, 'qty' => 3, 'discount' => 3000, 'note' => 'Panas'],
                ['product_id' => $roti->id, 'qty' => 2],
            ],
        ]);

        $original = OpenBill::with('items')->findOrFail($bill['id']);
        $kopiItem = $original->items->firstWhere('product_id', $kopi->id);
        $rotiItem = $original->items->firstWhere('product_id', $roti->id);

        $ticket = KitchenTicket::with('items')->firstOrFail();

        $response = $this->actingAs($user)->postJson(
            route('kasir.open-bills.split', $bill['id']),
            ['items' => [
                ['open_bill_item_id' => $kopiItem->id, 'qty' => 1],
                ['open_bill_item_id' => $rotiItem->id, 'qty' => 2],
            ]],
        );

        $response->assertOk()
            ->assertJsonPath('open_bill.id', $bill['id'])
            ->assertJsonPath('open_bill.total', 34000)
            ->assertJsonPath('split_bill.label', 'Dine-in · Meja 5 · Budi')
            ->assertJsonPath('split_bill.total', 41000);

        $splitId = $response->json('split_bill.id');

        $this->assertSame(2, OpenBill::count());
        $this->assertNotSame($bill['id'], $splitId);

        $split = OpenBill::with('items')->findOrFail($splitId);
        $this->assertStringStartsWith('OB-'.today()->format('Ymd').'-', $split->code);
        $this->assertNotSame($original->fresh()->code, $split->code);
        $this->assertTrue($split->skip_kitchen_ticket);
        $this->assertSame('Cepat ya', $split->note);

        // Item kopi: qty 1 pindah dengan diskon proporsional 1000, sisanya qty 2 diskon 2000.
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $splitId,
            'product_id' => $kopi->id,
            'qty' => 1,
            'discount' => 1000,
            'note' => 'Panas',
        ]);
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $bill['id'],
            'product_id' => $kopi->id,
            'qty' => 2,
            'discount' => 2000,
        ]);

        // Item roti pindah penuh (baris yang sama dipindahkan).
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $splitId,
            'id' => $rotiItem->id,
            'qty' => 2,
        ]);
        $this->assertSame(1, $original->fresh()->items()->count());

        // Tiket dapur tetap satu dan tidak berubah (dapur tidak memasak ulang).
        $this->assertSame(1, KitchenTicket::count());
        $ticket->refresh();
        $this->assertSame($bill['id'], $ticket->open_bill_id);
        $this->assertSame(2, $ticket->items()->count());
        $this->assertDatabaseHas('kitchen_ticket_items', [
            'kitchen_ticket_id' => $ticket->id,
            'product_id' => $kopi->id,
            'qty' => 3,
        ]);
    }

    public function test_split_rejects_invalid_requests(): void
    {
        $user = User::factory()->create();
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $roti = $this->makeProduct('RT-001', 'Roti Bakar', 12000);

        $bill = $this->saveBill($user, [
            'items' => [
                ['product_id' => $kopi->id, 'qty' => 2],
                ['product_id' => $roti->id, 'qty' => 1],
            ],
        ]);

        $other = $this->saveBill($user, [
            'table_number' => '6',
            'items' => [['product_id' => $roti->id, 'qty' => 1]],
        ]);

        $original = OpenBill::with('items')->findOrFail($bill['id']);
        $kopiItem = $original->items->firstWhere('product_id', $kopi->id);
        $rotiItem = $original->items->firstWhere('product_id', $roti->id);
        $otherItem = OpenBill::with('items')->findOrFail($other['id'])->items->first();

        // Qty melebihi qty pesanan.
        $this->actingAs($user)->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [['open_bill_item_id' => $kopiItem->id, 'qty' => 3]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.qty');

        // Item milik pesanan lain.
        $this->actingAs($user)->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [['open_bill_item_id' => $otherItem->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.open_bill_item_id');

        // Semua item dipisah -> pesanan asal kosong.
        $this->actingAs($user)->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [
                ['open_bill_item_id' => $kopiItem->id, 'qty' => 2],
                ['open_bill_item_id' => $rotiItem->id, 'qty' => 1],
            ],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        // Permintaan tanpa item.
        $this->actingAs($user)->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertSame(2, OpenBill::count());
        $this->assertSame(2, $original->fresh()->items()->count());
        $this->assertSame(1, $otherItem->fresh()->qty);
    }

    public function test_paying_a_split_bill_does_not_create_a_duplicate_kitchen_ticket(): void
    {
        $user = User::factory()->create();
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $bill = $this->saveBill($user, [
            'items' => [['product_id' => $kopi->id, 'qty' => 2]],
        ]);

        $original = OpenBill::with('items')->findOrFail($bill['id']);
        $item = $original->items->first();

        $splitId = $this->actingAs($user)->postJson(route('kasir.open-bills.split', $bill['id']), [
            'items' => [['open_bill_item_id' => $item->id, 'qty' => 1]],
        ])->assertOk()->json('split_bill.id');

        $this->assertSame(1, KitchenTicket::count());

        // Lunasi pesanan hasil pisah: tidak boleh membuat tiket dapur baru.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $kopi->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20000]],
            'order_type' => 'dine_in',
            'table_number' => '5',
            'open_bill_id' => $splitId,
        ])->assertOk();

        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, KitchenTicket::count());
        $this->assertSame(1, OpenBill::count());
        $this->assertSame(9, $kopi->fresh()->stock);

        // Lunasi pesanan asal: tiket dapurnya tertaut ke transaksi ini.
        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $kopi->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20000]],
            'order_type' => 'dine_in',
            'table_number' => '5',
            'open_bill_id' => $bill['id'],
        ])->assertOk();

        $this->assertSame(2, Transaction::count());
        $this->assertSame(0, OpenBill::count());
        $this->assertSame(1, KitchenTicket::count());

        $ticket = KitchenTicket::firstOrFail();
        $this->assertSame(Transaction::latest('id')->firstOrFail()->id, $ticket->transaction_id);
        $this->assertNull($ticket->open_bill_id);
        $this->assertSame(8, $kopi->fresh()->stock);
    }
}
