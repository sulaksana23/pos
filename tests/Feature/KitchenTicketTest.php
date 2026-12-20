<?php

namespace Tests\Feature;

use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KitchenTicketTest extends TestCase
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

    private function saveBill(User $user, Product $product, array $overrides = []): array
    {
        return $this->actingAs($user)->postJson(route('kasir.open-bills.store'), array_merge([
            'order_type' => 'dine_in',
            'table_number' => '5',
            'customer_name' => 'Budi',
            'note' => 'Cepat ya',
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa gula'],
            ],
        ], $overrides))->assertOk()->json('open_bill');
    }

    public function test_saving_open_bill_creates_pending_kitchen_ticket_with_item_notes(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $bill = $this->saveBill($user, $product);

        $ticket = KitchenTicket::with('items')->firstOrFail();
        $this->assertStringStartsWith('KT-'.today()->format('Ymd').'-', $ticket->ticket_no);
        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->status);
        $this->assertSame('Antri', $ticket->statusLabel());
        $this->assertSame($bill['id'], $ticket->open_bill_id);
        $this->assertNull($ticket->transaction_id);
        $this->assertSame('Dine-in · Meja 5 · Budi', $ticket->orderLabel());
        $this->assertSame('Cepat ya', $ticket->note);
        $this->assertSame($user->id, $ticket->user_id);
        $this->assertCount(1, $ticket->items);
        $this->assertSame('Tanpa gula', $ticket->items->first()->note);
        $this->assertSame(2, $ticket->items->first()->qty);
        $this->assertSame('Minuman', $ticket->items->first()->product_category);
    }

    public function test_updating_open_bill_keeps_status_when_items_same_and_resets_when_items_change(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $bill = $this->saveBill($user, $product);
        $ticket = KitchenTicket::firstOrFail();
        $ticket->transitionTo(KitchenTicket::STATUS_COOKING);
        $this->assertSame(KitchenTicket::STATUS_COOKING, $ticket->fresh()->status);

        // Simpan ulang dengan item sama (hanya catatan pesanan berubah): tiket tidak diulang ke antrian.
        $this->saveBill($user, $product, [
            'open_bill_id' => $bill['id'],
            'note' => 'Tambah sambal',
        ]);

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_COOKING, $ticket->status);
        $this->assertSame('Tambah sambal', $ticket->note);
        $this->assertSame(1, KitchenTicket::count());

        // Tambah item: tiket dikembalikan ke antrian dan itemnya diperbarui.
        $this->saveBill($user, $product, [
            'open_bill_id' => $bill['id'],
            'items' => [
                ['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa gula'],
                ['product_id' => $product->id, 'qty' => 1, 'note' => 'Extra shot'],
            ],
        ]);

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->status);
        $this->assertNull($ticket->started_at);
        $this->assertSame(1, KitchenTicket::count());
        $this->assertSame(2, $ticket->items()->count());
        $this->assertDatabaseHas('kitchen_ticket_items', [
            'kitchen_ticket_id' => $ticket->id,
            'qty' => 1,
            'note' => 'Extra shot',
        ]);
    }

    public function test_paying_open_bill_links_ticket_to_transaction_and_keeps_status(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $bill = $this->saveBill($user, $product);
        $ticket = KitchenTicket::firstOrFail();
        $ticket->transitionTo(KitchenTicket::STATUS_COOKING);
        $ticket->transitionTo(KitchenTicket::STATUS_READY);

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 2, 'note' => 'Tanpa gula']],
            'payments' => [['method' => 'cash', 'amount' => 50000]],
            'order_type' => 'dine_in',
            'table_number' => '5',
            'customer_name' => 'Budi',
            'open_bill_id' => $bill['id'],
        ])->assertOk();

        $transaction = Transaction::firstOrFail();

        $ticket->refresh();
        $this->assertSame($transaction->id, $ticket->transaction_id);
        $this->assertNull($ticket->open_bill_id);
        $this->assertSame(KitchenTicket::STATUS_READY, $ticket->status);
        $this->assertSame(1, KitchenTicket::count());
        $this->assertSame(0, OpenBill::count());
    }

    public function test_direct_sale_without_open_bill_creates_kitchen_ticket(): void
    {
        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1, 'note' => 'Panas']],
            'cash' => 20000,
            'order_type' => 'takeaway',
        ])->assertOk();

        $transaction = Transaction::firstOrFail();
        $ticket = KitchenTicket::with('items')->firstOrFail();

        $this->assertSame($transaction->id, $ticket->transaction_id);
        $this->assertNull($ticket->open_bill_id);
        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->status);
        $this->assertSame('Takeaway', $ticket->orderLabel());
        $this->assertSame('Panas', $ticket->items->first()->note);
    }

    public function test_kasir_can_open_kitchen_screen_and_advance_ticket_status(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->saveBill($kasir, $product);

        $ticket = KitchenTicket::firstOrFail();

        $this->actingAs($kasir)->get(route('kitchen.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_no)
            ->assertSee('Dine-in · Meja 5 · Budi')
            ->assertSee('Tanpa gula')
            ->assertSee('Cepat ya');

        $this->actingAs($kasir)->post(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_COOKING,
        ])->assertRedirect()->assertSessionHas('success');

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_COOKING, $ticket->status);
        $this->assertNotNull($ticket->started_at);
        $this->assertNull($ticket->ready_at);

        $this->actingAs($kasir)->post(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_READY,
        ])->assertRedirect()->assertSessionHas('success');

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_READY, $ticket->status);
        $this->assertNotNull($ticket->ready_at);

        // Tiket siap tidak tampil lagi di layar dapur (kolom siap masih tampil sampai selesai).
        $this->actingAs($kasir)->get(route('kitchen.index'))->assertOk()->assertSee($ticket->ticket_no);

        $this->actingAs($kasir)->post(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_COMPLETED,
        ])->assertRedirect()->assertSessionHas('success');

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_COMPLETED, $ticket->status);
        $this->assertNotNull($ticket->completed_at);

        // Tiket selesai hilang dari layar dapur dan tidak bisa diubah lagi.
        $this->actingAs($kasir)->get(route('kitchen.index'))->assertOk()
            ->assertViewHas('columns', fn (array $columns) => collect($columns)->flatten()->isEmpty());

        $this->actingAs($kasir)->post(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_PENDING,
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame(KitchenTicket::STATUS_COMPLETED, $ticket->fresh()->status);
    }

    public function test_invalid_status_transition_is_rejected_for_json_and_form_requests(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->saveBill($kasir, $product);
        $ticket = KitchenTicket::firstOrFail();

        // Antri tidak boleh langsung ke Siap atau Selesai.
        $this->actingAs($kasir)->postJson(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_READY,
        ])->assertStatus(422);

        $this->actingAs($kasir)->postJson(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_COMPLETED,
        ])->assertStatus(422);

        $this->actingAs($kasir)->postJson(route('kitchen.status', $ticket), [
            'status' => 'unknown',
        ])->assertStatus(422)->assertJsonValidationErrors('status');

        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->fresh()->status);

        // Dari Dimasak boleh mundur ke Antri (salah klik).
        $this->actingAs($kasir)->postJson(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_COOKING,
        ])->assertOk()->assertJsonPath('ticket.status', KitchenTicket::STATUS_COOKING);

        $this->actingAs($kasir)->postJson(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_PENDING,
        ])->assertOk()->assertJsonPath('ticket.status', KitchenTicket::STATUS_PENDING);

        $this->assertNull($ticket->fresh()->started_at);
    }

    public function test_kitchen_feed_reports_counts_and_changes(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->saveBill($kasir, $product);

        $first = $this->actingAs($kasir)->getJson(route('kitchen.feed'))
            ->assertOk()
            ->assertJsonPath('counts.pending', 1)
            ->assertJsonPath('counts.cooking', 0)
            ->assertJsonPath('counts.ready', 0)
            ->assertJsonPath('tickets.0.label', 'Dine-in · Meja 5 · Budi')
            ->json();

        $ticket = KitchenTicket::firstOrFail();
        $this->actingAs($kasir)->post(route('kitchen.status', $ticket), [
            'status' => KitchenTicket::STATUS_COOKING,
        ])->assertRedirect();

        $second = $this->actingAs($kasir)->getJson(route('kitchen.feed'))
            ->assertOk()
            ->assertJsonPath('counts.pending', 0)
            ->assertJsonPath('counts.cooking', 1)
            ->json();

        $this->assertNotSame($first['signature'], $second['signature']);
    }

    public function test_printing_kitchen_ticket_shows_items_and_notes(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->saveBill($kasir, $product);
        $ticket = KitchenTicket::firstOrFail();

        $this->actingAs($kasir)->get(route('kitchen.print', $ticket))
            ->assertOk()
            ->assertSee('TIKET DAPUR')
            ->assertSee($ticket->ticket_no)
            ->assertSee('Dine-in · Meja 5 · Budi')
            ->assertSee('2x')
            ->assertSee('Kopi Susu')
            ->assertSee('CATATAN: Tanpa gula')
            ->assertSee('CATATAN PESANAN: Cepat ya');
    }

    public function test_deleting_open_bill_removes_its_ticket_and_voiding_sale_completes_ticket(): void
    {
        $admin = User::factory()->admin()->create();
        $product = $this->makeProduct();

        $bill = $this->saveBill($admin, $product);
        $billTicket = KitchenTicket::firstOrFail();

        $this->actingAs($admin)->deleteJson(route('kasir.open-bills.destroy', $bill['id']))
            ->assertOk();

        $this->assertDatabaseMissing('kitchen_tickets', ['id' => $billTicket->id]);
        $this->assertSame(0, KitchenTicket::count());

        // Penjualan langsung lalu di-void: tiket dapurnya ikut selesai.
        $this->actingAs($admin)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
        ])->assertOk();

        $transaction = Transaction::firstOrFail();
        $ticket = KitchenTicket::where('transaction_id', $transaction->id)->firstOrFail();
        $this->assertSame(KitchenTicket::STATUS_PENDING, $ticket->status);

        $this->actingAs($admin)->post(route('transactions.void', $transaction), [
            'reason' => 'Salah input',
        ])->assertRedirect(route('transactions.show', $transaction));

        $ticket->refresh();
        $this->assertSame(KitchenTicket::STATUS_COMPLETED, $ticket->status);
        $this->assertNotNull($ticket->completed_at);
    }
}
