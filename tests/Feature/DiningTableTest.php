<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\TableReservation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DiningTableTest extends TestCase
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

    private function makeTable(string $number, array $attributes = []): DiningTable
    {
        return DiningTable::create(array_merge([
            'number' => $number,
            'capacity' => 4,
            'is_active' => true,
        ], $attributes));
    }

    private function saveBill(User $user, Product $product, array $overrides = []): array
    {
        return $this->actingAs($user)->postJson(route('kasir.open-bills.store'), array_merge([
            'order_type' => 'dine_in',
            'table_number' => '5',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ], $overrides))->assertOk()->json('open_bill');
    }

    public function test_kasir_cannot_manage_tables(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');

        $this->actingAs($kasir)->get(route('tables.index'))->assertForbidden();
        $this->actingAs($kasir)->post(route('tables.store'), ['number' => '6'])->assertForbidden();
        $this->actingAs($kasir)->put(route('tables.update', $table), ['number' => '7'])->assertForbidden();
        $this->actingAs($kasir)->delete(route('tables.destroy', $table))->assertForbidden();

        $this->assertSame(1, DiningTable::count());
        $this->assertSame('5', $table->fresh()->number);
    }

    public function test_admin_can_create_update_and_delete_table(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('tables.store'), [
            'number' => ' A1 ',
            'capacity' => 6,
            'is_active' => 1,
        ])->assertRedirect(route('tables.index'))->assertSessionHas('success');

        $table = DiningTable::firstOrFail();
        $this->assertSame('A1', $table->number);
        $this->assertSame(6, $table->capacity);
        $this->assertTrue($table->is_active);

        // Nomor unik.
        $this->actingAs($admin)->post(route('tables.store'), ['number' => 'A1'])
            ->assertSessionHasErrors('number');

        // Kapasitas wajib bilangan bulat positif bila diisi.
        $this->actingAs($admin)->post(route('tables.store'), ['number' => 'B2', 'capacity' => 0])
            ->assertSessionHasErrors('capacity');

        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => 'A2',
            'capacity' => 8,
            'is_active' => 0,
        ])->assertRedirect(route('tables.index'))->assertSessionHas('success');

        $table->refresh();
        $this->assertSame('A2', $table->number);
        $this->assertSame(8, $table->capacity);
        $this->assertFalse($table->is_active);

        $this->actingAs($admin)->delete(route('tables.destroy', $table))
            ->assertRedirect(route('tables.index'))->assertSessionHas('success');

        $this->assertSame(0, DiningTable::count());
    }

    public function test_index_shows_occupancy_summary(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        $this->makeTable('5');
        $this->makeTable('6');
        $this->makeTable('7', ['is_active' => false]);

        $this->saveBill($kasir, $product, ['table_number' => '5']);

        $this->actingAs($admin)->get(route('tables.index'))->assertOk()
            ->assertSee('Meja')
            ->assertSee('Terisi')
            ->assertSee('Kosong')
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 3
                && $summary['active'] === 2
                && $summary['occupied'] === 1);
    }

    public function test_floor_plan_shows_occupancy_and_todays_active_reservations(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        $table5 = $this->makeTable('5');
        $table6 = $this->makeTable('6');
        $table7 = $this->makeTable('7');
        $table9 = $this->makeTable('9', ['is_active' => false]);

        $bill = $this->saveBill($kasir, $product, [
            'table_number' => '5',
            'customer_name' => 'Budi Pemesan',
        ]);

        $makeReservation = fn (DiningTable $table, string $name, $when) => TableReservation::create([
            'dining_table_id' => $table->id,
            'table_number' => $table->number,
            'customer_name' => $name,
            'party_size' => 2,
            'reserved_at' => $when,
            'status' => TableReservation::STATUS_BOOKED,
        ]);

        // Meja 5 terisi sekaligus ada reservasi hari ini.
        $makeReservation($table5, 'Reservasi Meja Terisi', today()->setTime(19, 0));
        // Meja 6 kosong dengan reservasi hari ini -> hitungan "terpesan".
        $makeReservation($table6, 'Siti Reservasi', today()->setTime(19, 0));
        // Meja 7: reservasi batal & besok tidak boleh tampil di denah.
        $makeReservation($table7, 'Tamu Dibatalkan', today()->setTime(12, 0))
            ->update(['status' => TableReservation::STATUS_CANCELLED]);
        $makeReservation($table7, 'Tamu Besok', today()->addDay()->setTime(19, 0));
        // Meja nonaktif tidak dihitung reservasinya di ringkasan.
        $makeReservation($table9, 'Tamu Meja Nonaktif', today()->setTime(19, 0));

        $this->actingAs($admin)->get(route('tables.index'))
            ->assertOk()
            ->assertSee('Denah Meja')
            ->assertSee('Siap dipakai')
            ->assertSee('Meja dinonaktifkan')
            ->assertSee($bill['code'])
            ->assertSee('Budi Pemesan')
            ->assertSee('Reservasi Meja Terisi')
            ->assertSee('Siti Reservasi')
            ->assertDontSee('Tamu Dibatalkan')
            ->assertDontSee('Tamu Besok')
            ->assertDontSee('Tamu Meja Nonaktif')
            ->assertViewHas('summary', fn (array $summary) => $summary['total'] === 4
                && $summary['active'] === 3
                && $summary['occupied'] === 1
                && $summary['reserved'] === 1
                && $summary['reservations'] === 2);
    }

    public function test_open_bill_requires_a_valid_active_table_when_tables_are_configured(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        $this->makeTable('5');
        $this->makeTable('9', ['is_active' => false]);

        // Tanpa nomor meja -> ditolak untuk dine-in.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        // Meja yang tidak terdaftar -> ditolak.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '99',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        // Meja nonaktif -> ditolak.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '9',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        // Meja terdaftar -> tersimpan.
        $this->saveBill($kasir, $product, ['table_number' => '5']);
        $this->assertSame(1, OpenBill::count());

        // Takeaway tidak butuh meja.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $this->assertSame(2, OpenBill::count());
    }

    public function test_sale_with_table_must_reference_an_existing_table(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->makeTable('5');

        $this->actingAs($kasir)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'dine_in',
            'table_number' => '99',
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        $this->actingAs($kasir)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'dine_in',
            'table_number' => '5',
        ])->assertOk()->assertJsonPath('order_label', 'Dine-in · Meja 5');
    }

    public function test_kasir_page_lists_active_tables_for_the_picker(): void
    {
        $kasir = User::factory()->create();
        $this->makeTable('5', ['capacity' => 4]);
        $this->makeTable('A1', ['capacity' => 2]);
        $this->makeTable('9', ['is_active' => false]);

        $this->actingAs($kasir)->get(route('kasir'))
            ->assertOk()
            ->assertSee('Pilih meja')
            ->assertViewHas('tables', function ($tables) {
                return $tables->pluck('number')->all() === ['5', 'A1']
                    && $tables->first()['capacity'] === 4;
            });
    }

    public function test_open_bill_can_be_moved_to_a_free_table_and_kitchen_ticket_follows(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $this->makeTable('5');
        $this->makeTable('6');
        $this->makeTable('7');

        $bill = $this->saveBill($kasir, $product, ['table_number' => '5']);
        $ticket = KitchenTicket::firstOrFail();
        $this->assertSame('5', $ticket->table_number);

        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => '6',
        ])->assertOk()
            ->assertJsonPath('open_bill.table_number', '6')
            ->assertJsonPath('open_bill.label', 'Dine-in · Meja 6');

        $this->assertSame('6', OpenBill::firstOrFail()->table_number);
        $this->assertSame('6', $ticket->fresh()->table_number);
        $this->assertSame(1, KitchenTicket::count());

        // Meja tujuan yang sudah terisi ditolak.
        $this->saveBill($kasir, $product, ['table_number' => '7']);

        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => '7',
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        $this->assertSame('6', OpenBill::find($bill['id'])->table_number);

        // Meja tidak dikenal ditolak.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => '99',
        ])->assertStatus(422)->assertJsonValidationErrors('table_number');

        // Pindah ke meja yang sama tidak mengubah apa pun.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => '6',
        ])->assertOk()->assertJsonPath('open_bill.table_number', '6');
    }

    public function test_table_with_open_bill_cannot_be_deleted_or_renumbered(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();
        $product = $this->makeProduct();
        $table = $this->makeTable('5');
        $this->makeTable('8');

        $bill = $this->saveBill($kasir, $product, ['table_number' => '5']);

        $this->actingAs($admin)->delete(route('tables.destroy', $table))
            ->assertRedirect(route('tables.index'))->assertSessionHas('error');
        $this->assertSame('5', $table->fresh()->number);

        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => '6',
            'capacity' => 4,
            'is_active' => 1,
        ])->assertRedirect(route('tables.index'))->assertSessionHas('error');
        $this->assertSame('5', $table->fresh()->number);

        // Kapasitas boleh diubah walau meja terisi.
        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => '5',
            'capacity' => 6,
            'is_active' => 1,
        ])->assertRedirect(route('tables.index'))->assertSessionHas('success');
        $this->assertSame(6, $table->fresh()->capacity);

        // Setelah pesanan dipindah, nomor meja boleh diganti.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => '8',
        ])->assertOk();

        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => '5A',
            'capacity' => 6,
            'is_active' => 1,
        ])->assertRedirect(route('tables.index'))->assertSessionHas('success');
        $this->assertSame('5A', $table->fresh()->number);
    }

    public function test_free_text_table_still_works_when_no_tables_are_configured(): void
    {
        $kasir = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($kasir)->get(route('kasir'))
            ->assertOk()
            ->assertViewHas('tables', fn ($tables) => $tables->isEmpty());

        $bill = $this->saveBill($kasir, $product, ['table_number' => 'Patio 2']);
        $this->assertSame('Patio 2', $bill['table_number']);

        // Pindah meja tetap bisa dengan teks bebas saat master meja belum diatur.
        $this->actingAs($kasir)->postJson(route('kasir.open-bills.move', $bill['id']), [
            'table_number' => 'Teras 1',
        ])->assertOk()->assertJsonPath('open_bill.table_number', 'Teras 1');
    }

    public function test_demo_seeder_gives_every_table_a_qr_token(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertGreaterThan(0, DiningTable::count());
        $this->assertSame(0, DiningTable::whereNull('public_token')->count());
    }
}
