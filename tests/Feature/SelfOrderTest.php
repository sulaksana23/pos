<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\KitchenTicketItem;
use App\Models\OpenBill;
use App\Models\OpenBillItem;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SelfOrderTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(string $sku, string $name, int $price, array $attributes = []): Product
    {
        return Product::create(array_merge([
            'sku' => $sku,
            'name' => $name,
            'category' => 'Minuman',
            'price' => $price,
            'cost' => (int) ($price / 2),
            'stock' => 10,
            'stock_alert' => 2,
            'is_active' => true,
        ], $attributes));
    }

    private function makeTable(string $number, array $attributes = []): DiningTable
    {
        return DiningTable::create(array_merge([
            'number' => $number,
            'capacity' => 4,
            'is_active' => true,
        ], $attributes));
    }

    public function test_self_order_page_loads_with_table_token_and_guards_invalid_tokens(): void
    {
        $table = $this->makeTable('5');
        $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $inactive = $this->makeTable('6', ['is_active' => false]);

        $this->assertNotEmpty($table->public_token);
        $this->assertSame(32, strlen($table->public_token));

        // Tanpa login pun halaman bisa dibuka.
        $this->get(route('self-order.show', $table->public_token))
            ->assertOk()
            ->assertSee('Meja 5')
            ->assertSee('Kopi Susu')
            ->assertSee('Pesan mandiri');

        $this->get('/order/token-yang-tidak-ada')->assertNotFound();
        $this->get(route('self-order.show', $inactive->public_token))->assertNotFound();
    }

    public function test_customer_can_submit_order_and_it_becomes_open_bill_and_kitchen_ticket(): void
    {
        $table = $this->makeTable('5');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $response = $this->postJson(route('self-order.store', $table->public_token), [
            'customer_name' => 'Budi',
            'note' => 'Cepat ya',
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa es'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('open_bill.label', 'Dine-in · Meja 5 · Budi')
            ->assertJsonPath('open_bill.source', 'qr')
            ->assertJsonPath('open_bill.items_count', 2)
            ->assertJsonPath('open_bill.total', 36000)
            ->assertJsonPath('open_bill.status_key', 'pending')
            ->assertJsonPath('open_bill.status_label', 'Menunggu diproses')
            ->assertJsonPath('open_bill.status_step', 1)
            ->assertJsonPath('open_bill.timeline.0.done', true)
            ->assertJsonPath('open_bill.timeline.1.done', false);

        $bill = OpenBill::with('items')->firstOrFail();
        $this->assertStringStartsWith('OB-'.today()->format('Ymd').'-', $bill->code);
        $this->assertSame('qr', $bill->source);
        $this->assertSame('5', $bill->table_number);
        $this->assertNull($bill->user_id);
        $this->assertSame('Budi', $bill->customer_name);
        $this->assertSame('Cepat ya', $bill->note);
        $this->assertSame('Tanpa es', $bill->items->first()->note);
        // Stok belum berkurang karena pesanan belum dibayar.
        $this->assertSame(10, $product->fresh()->stock);

        $ticket = KitchenTicket::with('items')->firstOrFail();
        $this->assertSame($bill->id, $ticket->open_bill_id);
        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->status);
        $this->assertNull($ticket->user_id);
        $this->assertSame('5', $ticket->table_number);
        $this->assertSame(2, $ticket->items->first()->qty);
        $this->assertSame('Tanpa es', $ticket->items->first()->note);

        // Pesanan muncul di layar kasir sebagai pesanan terbuka.
        $kasir = User::factory()->create();
        $this->actingAs($kasir)->get(route('kasir'))
            ->assertOk()
            ->assertSee($bill->code);

        // Kasir melunasi pesanan QR: stok berkurang & tiket dapur tertaut transaksi.
        $this->actingAs($kasir)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa es']],
            'payments' => [['method' => 'cash', 'amount' => 50000]],
            'order_type' => 'dine_in',
            'table_number' => '5',
            'customer_name' => 'Budi',
            'open_bill_id' => $bill->id,
        ])->assertOk()->assertJsonPath('total', 36000);

        $this->assertSame(0, OpenBill::count());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(8, $product->fresh()->stock);
        $this->assertSame(1, KitchenTicket::count());
        $this->assertSame(Transaction::firstOrFail()->id, KitchenTicket::firstOrFail()->transaction_id);
    }

    public function test_second_self_order_from_same_table_appends_to_the_same_open_bill(): void
    {
        $table = $this->makeTable('5');
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $roti = $this->makeProduct('RT-001', 'Roti Bakar', 12000, ['category' => 'Makanan']);

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $kopi->id, 'qty' => 1, 'note' => 'Tanpa es']],
        ])->assertOk();

        $firstBillId = OpenBill::firstOrFail()->id;

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [
                ['product_id' => $kopi->id, 'qty' => 1, 'note' => 'Tanpa es'],
                ['product_id' => $roti->id, 'qty' => 1],
            ],
        ])->assertOk()
            ->assertJsonPath('open_bill.id', $firstBillId)
            ->assertJsonPath('open_bill.items_count', 3)
            ->assertJsonPath('open_bill.total', 48000);

        $this->assertSame(1, OpenBill::count());
        $bill = OpenBill::with('items')->firstOrFail();
        $this->assertSame(2, $bill->items()->count());
        $this->assertDatabaseHas('open_bill_items', [
            'open_bill_id' => $bill->id,
            'product_id' => $kopi->id,
            'qty' => 2,
            'note' => 'Tanpa es',
        ]);

        // Tiket dapur tetap satu dan itemnya ikut bertambah.
        $this->assertSame(1, KitchenTicket::count());
        $ticket = KitchenTicket::with('items')->firstOrFail();
        $this->assertSame(2, $ticket->items()->count());
        $this->assertDatabaseHas('kitchen_ticket_items', [
            'kitchen_ticket_id' => $ticket->id,
            'product_id' => $kopi->id,
            'qty' => 2,
        ]);

        // Halaman pesan mandiri menampilkan pesanan yang sudah terkirim.
        $this->get(route('self-order.show', $table->public_token))
            ->assertOk()
            ->assertSee($bill->code)
            ->assertSee('Pesanan Meja 5');
    }

    public function test_self_order_validates_stock_and_active_products(): void
    {
        $table = $this->makeTable('5');
        $kopi = $this->makeProduct('KP-001', 'Kopi Susu', 18000, ['stock' => 3]);
        $inactive = $this->makeProduct('RT-001', 'Roti Lama', 12000, ['is_active' => false]);

        // Qty melebihi stok ditolak.
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $kopi->id, 'qty' => 4]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->assertSame(0, OpenBill::count());

        // Produk nonaktif ditolak.
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $inactive->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        // Produk tidak dikenal & daftar kosong ditolak.
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => 99999, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('items.0.product_id');

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        // Putaran pertama lolos (qty 2 dari stok 3).
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $kopi->id, 'qty' => 2]],
        ])->assertOk();

        // Putaran kedua membuat total pesanan melebihi stok -> ditolak, isi pesanan tidak berubah.
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $kopi->id, 'qty' => 2]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $bill = OpenBill::with('items')->firstOrFail();
        $this->assertSame(2, $bill->items->first()->qty);
    }

    public function test_customer_sees_order_status_progress_and_paid_state(): void
    {
        $table = $this->makeTable('5');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);
        $url = route('self-order.status', $table->public_token);

        $billId = $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk()
            ->assertJsonPath('open_bill.status_key', 'pending')
            ->assertJsonPath('open_bill.status_label', 'Menunggu diproses')
            ->assertJsonPath('open_bill.status_hint', 'Pesanan sudah diterima dan menunggu antrian dapur.')
            ->assertJsonPath('open_bill.status_step', 1)
            ->assertJsonPath('open_bill.queue_ahead', 0)
            ->assertJsonCount(4, 'open_bill.timeline')
            ->assertJsonPath('open_bill.timeline.0.label', 'Diterima')
            ->assertJsonPath('open_bill.timeline.0.done', true)
            ->assertJsonPath('open_bill.timeline.1.done', false)
            ->assertJsonPath('open_bill.timeline.3.done', false)
            ->json('open_bill.id');

        $ticket = KitchenTicket::firstOrFail();

        // Dapur mulai memasak -> pelanggan melihat "Sedang disiapkan".
        $ticket->transitionTo(KitchenTicket::STATUS_COOKING);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('open_bill.id', $billId)
            ->assertJsonPath('open_bill.status_key', 'cooking')
            ->assertJsonPath('open_bill.status_label', 'Sedang disiapkan')
            ->assertJsonPath('open_bill.status_step', 2)
            ->assertJsonPath('open_bill.timeline.1.done', true)
            ->assertJsonPath('open_bill.timeline.2.done', false);

        $this->assertNotNull($ticket->fresh()->started_at);

        $this->get(route('self-order.show', $table->public_token))
            ->assertOk()
            ->assertSee('Sedang disiapkan');

        // Pesanan siap diantar -> "Siap disajikan".
        $ticket->refresh()->transitionTo(KitchenTicket::STATUS_READY);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('open_bill.status_key', 'ready')
            ->assertJsonPath('open_bill.status_label', 'Siap disajikan')
            ->assertJsonPath('open_bill.status_step', 3)
            ->assertJsonPath('open_bill.timeline.2.done', true)
            ->assertJsonPath('open_bill.timeline.3.done', false);

        // Dapur selesai -> "Sudah disajikan".
        $ticket->refresh()->transitionTo(KitchenTicket::STATUS_COMPLETED);

        $this->getJson($url)->assertOk()
            ->assertJsonPath('open_bill.status_key', 'completed')
            ->assertJsonPath('open_bill.status_label', 'Sudah disajikan')
            ->assertJsonPath('open_bill.timeline.3.done', true);

        $this->assertNotNull($ticket->fresh()->completed_at);

        $this->get(route('self-order.show', $table->public_token))
            ->assertOk()
            ->assertSee('Sudah disajikan');

        // Kasir melunasi -> pesanan tidak aktif lagi dan ditandai sudah dibayar.
        $kasir = User::factory()->create();

        $this->actingAs($kasir)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 20000]],
            'order_type' => 'dine_in',
            'table_number' => '5',
            'open_bill_id' => $billId,
        ])->assertOk();

        $this->getJson($url)->assertOk()
            ->assertJsonPath('open_bill', null)
            ->assertJsonPath('paid', true);
    }

    public function test_status_endpoint_counts_queue_ahead_and_handles_missing_orders(): void
    {
        $tableA = $this->makeTable('5');
        $tableB = $this->makeTable('6');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $this->postJson(route('self-order.store', $tableA->public_token), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $this->postJson(route('self-order.store', $tableB->public_token), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $this->getJson(route('self-order.status', $tableA->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill.queue_ahead', 0);

        $this->getJson(route('self-order.status', $tableB->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill.status_key', 'pending')
            ->assertJsonPath('open_bill.queue_ahead', 1);

        // Meja tanpa pesanan -> open_bill null dan belum dibayar.
        $tableC = $this->makeTable('7');

        $this->getJson(route('self-order.status', $tableC->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill', null)
            ->assertJsonPath('paid', false);

        // Pesanan dihapus kasir (batal) -> tidak ditandai sudah dibayar.
        $billB = OpenBill::where('table_number', '6')->firstOrFail();
        $this->actingAs(User::factory()->create())
            ->deleteJson(route('kasir.open-bills.destroy', $billB->id))
            ->assertOk();

        $this->getJson(route('self-order.status', $tableB->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill', null)
            ->assertJsonPath('paid', false);

        $this->getJson('/order/token-tidak-ada/status')->assertNotFound();
    }

    public function test_table_qr_page_is_public_by_uuid_and_shows_link_and_qr(): void
    {
        $table = $this->makeTable('5');
        $admin = User::factory()->admin()->create();

        // Nomor urut meja tidak bisa ditebak dari alamatnya.
        $this->assertStringContainsString($table->uuid, route('tables.qr', $table));
        $this->get('/tables/'.$table->id.'/qr')->assertNotFound();
        $this->get(route('tables.qr', $table))->assertOk();

        $this->actingAs($admin)->get(route('tables.index'))
            ->assertOk()
            ->assertSee(route('tables.qr', $table), false);

        $this->actingAs($admin)->get(route('tables.qr', $table))
            ->assertOk()
            ->assertSee('Meja 5')
            ->assertSee('/order/'.$table->public_token, false)
            ->assertSee('<svg', false)
            ->assertSee('Cetak QR');
    }

    public function test_customer_can_cancel_pending_qr_order(): void
    {
        $table = $this->makeTable('5');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $this->postJson(route('self-order.store', $table->public_token), [
            'customer_name' => 'Budi',
            'items' => [['product_id' => $product->id, 'qty' => 2]],
        ])->assertOk();

        $this->assertSame(1, OpenBill::count());
        $this->assertSame(1, KitchenTicket::count());

        $this->postJson(route('self-order.cancel', $table->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill', null)
            ->assertJsonPath('message', 'Pesanan berhasil dibatalkan.');

        // Pesanan & tiket dapurnya hilang; stok tidak berubah.
        $this->assertSame(0, OpenBill::count());
        $this->assertSame(0, OpenBillItem::count());
        $this->assertSame(0, KitchenTicket::count());
        $this->assertSame(0, KitchenTicketItem::count());
        $this->assertSame(10, $product->fresh()->stock);

        $this->getJson(route('self-order.status', $table->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill', null)
            ->assertJsonPath('paid', false);

        // Pelanggan bisa memesan lagi setelah membatalkan.
        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertSame(1, OpenBill::count());
        $this->assertSame(1, KitchenTicket::count());
    }

    public function test_customer_cannot_cancel_order_once_kitchen_started_cooking(): void
    {
        $table = $this->makeTable('5');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $ticket = KitchenTicket::firstOrFail();
        $ticket->update(['status' => KitchenTicket::STATUS_COOKING, 'started_at' => now()]);

        $this->postJson(route('self-order.cancel', $table->public_token))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Pesanan sedang disiapkan dapur dan tidak bisa dibatalkan. Silakan hubungi kasir.');

        $this->assertSame(1, OpenBill::count());
        $this->assertSame(1, KitchenTicket::count());

        // Status tetap menampilkan pesanan sedang disiapkan.
        $this->getJson(route('self-order.status', $table->public_token))
            ->assertOk()
            ->assertJsonPath('open_bill.status_key', 'cooking');
    }

    public function test_cancel_without_qr_bill_is_rejected_and_leaves_cashier_bill_untouched(): void
    {
        $table = $this->makeTable('5');
        $product = $this->makeProduct('KP-001', 'Kopi Susu', 18000);

        // Meja kosong -> tidak ada pesanan untuk dibatalkan.
        $this->postJson(route('self-order.cancel', $table->public_token))
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tidak ada pesanan aktif untuk dibatalkan.');

        // Pesanan terbuka buatan kasir di meja yang sama tidak ikut terhapus.
        $kasir = User::factory()->create();
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '5',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $this->postJson(route('self-order.cancel', $table->public_token))
            ->assertStatus(422);

        $this->assertSame(1, OpenBill::count());
        $this->assertSame('kasir', OpenBill::firstOrFail()->source);

        $this->postJson('/order/token-tidak-ada/cancel')->assertNotFound();
    }

    public function test_repeated_lines_of_one_product_share_its_stock(): void
    {
        $product = $this->makeProduct('KP-001', 'Kopi', 15000, ['stock' => 3]);
        $table = $this->makeTable('5');
        $line = fn (string $note) => ['product_id' => $product->id, 'qty' => 2, 'note' => $note];

        $this->postJson(route('self-order.store', $table->public_token), ['items' => [$line('panas'), $line('dingin')]])->assertStatus(422);
        $this->assertSame(0, OpenBill::count());
    }
}
