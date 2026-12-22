<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\TableReservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TableReservationTest extends TestCase
{
    use RefreshDatabase;

    private function makeTable(string $number, array $attributes = []): DiningTable
    {
        return DiningTable::create(array_merge([
            'number' => $number,
            'capacity' => 4,
            'is_active' => true,
        ], $attributes));
    }

    private function makeReservation(DiningTable $table, array $attributes = []): TableReservation
    {
        return TableReservation::create(array_merge([
            'dining_table_id' => $table->id,
            'table_number' => $table->number,
            'customer_name' => 'Budi',
            'customer_phone' => '08123456789',
            'party_size' => 2,
            'reserved_at' => today()->setTime(19, 0),
            'note' => null,
            'status' => TableReservation::STATUS_BOOKED,
        ], $attributes));
    }

    public function test_guest_is_redirected_and_staff_can_open_reservations_page(): void
    {
        $this->get(route('reservations.index'))->assertRedirect(route('login'));

        $table = $this->makeTable('5');
        $kasir = User::factory()->create();
        $admin = User::factory()->admin()->create();
        $this->makeReservation($table, ['customer_name' => 'Siti']);

        $this->actingAs($kasir)->get(route('reservations.index'))
            ->assertOk()
            ->assertSee('Reservasi Meja')
            ->assertSee('Siti')
            ->assertSee('Meja 5');

        $this->actingAs($admin)->get(route('reservations.index'))->assertOk();
    }

    public function test_staff_can_create_reservation_for_an_active_table(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('A1');
        $inactive = $this->makeTable('9', ['is_active' => false]);

        $this->actingAs($kasir)->post(route('reservations.store'), [
            'dining_table_id' => $table->id,
            'customer_name' => '  Budi Santoso ',
            'customer_phone' => '08123',
            'party_size' => 4,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => '19:30',
            'note' => 'Dekat jendela',
        ])->assertRedirect(route('reservations.index', ['date' => today()->toDateString()]))
            ->assertSessionHas('success');

        $reservation = TableReservation::firstOrFail();
        $this->assertSame($table->id, $reservation->dining_table_id);
        $this->assertSame('A1', $reservation->table_number);
        $this->assertSame('Budi Santoso', $reservation->customer_name);
        $this->assertSame(4, $reservation->party_size);
        $this->assertSame('19:30', $reservation->reserved_at->format('H:i'));
        $this->assertSame(TableReservation::STATUS_BOOKED, $reservation->status);
        $this->assertSame($kasir->id, $reservation->user_id);

        // Meja nonaktif ditolak.
        $this->actingAs($kasir)->post(route('reservations.store'), [
            'dining_table_id' => $inactive->id,
            'customer_name' => 'Tamu',
            'party_size' => 2,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => '19:30',
        ])->assertSessionHasErrors('dining_table_id');

        // Validasi field wajib.
        $this->actingAs($kasir)->post(route('reservations.store'), [
            'dining_table_id' => $table->id,
            'customer_name' => '',
            'party_size' => 0,
            'reserved_date' => 'bukan-tanggal',
            'reserved_time' => '',
        ])->assertSessionHasErrors(['customer_name', 'party_size', 'reserved_date', 'reserved_time']);

        $this->assertSame(1, TableReservation::count());
    }

    public function test_reservation_conflict_window_is_90_minutes_per_table(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');
        $other = $this->makeTable('6');

        $this->makeReservation($table, ['reserved_at' => today()->setTime(19, 0)]);

        $payload = fn (DiningTable $target, string $time) => [
            'dining_table_id' => $target->id,
            'customer_name' => 'Tamu Baru',
            'party_size' => 2,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => $time,
        ];

        // 30 menit setelah reservasi yang ada -> bentrok.
        $this->actingAs($kasir)->post(route('reservations.store'), $payload($table, '19:30'))
            ->assertSessionHasErrors('reserved_time');

        // Slot beririsan (20:29 masih < 90 menit dari 19:00) -> bentrok.
        $this->actingAs($kasir)->post(route('reservations.store'), $payload($table, '20:29'))
            ->assertSessionHasErrors('reserved_time');

        // 90 menit pas setelah reservasi sebelumnya -> boleh.
        $this->actingAs($kasir)->post(route('reservations.store'), $payload($table, '20:30'))
            ->assertSessionHasNoErrors();

        // Meja lain di jam yang sama -> boleh.
        $this->actingAs($kasir)->post(route('reservations.store'), $payload($other, '19:00'))
            ->assertSessionHasNoErrors();

        $this->assertSame(3, TableReservation::count());

        // Reservasi yang dibatalkan tidak lagi memblokir slot.
        TableReservation::where('table_number', '6')->firstOrFail()
            ->update(['status' => TableReservation::STATUS_CANCELLED]);

        $this->actingAs($kasir)->post(route('reservations.store'), $payload($other, '19:00'))
            ->assertSessionHasNoErrors();

        $this->assertSame(4, TableReservation::count());
    }

    public function test_reservation_can_be_updated_only_while_booked(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');
        $other = $this->makeTable('6');
        $reservation = $this->makeReservation($table, ['reserved_at' => today()->setTime(19, 0)]);
        $this->makeReservation($other, ['reserved_at' => today()->setTime(19, 0)]);

        // Bentrok dengan meja lain -> ditolak.
        $this->actingAs($kasir)->put(route('reservations.update', $reservation), [
            'dining_table_id' => $other->id,
            'customer_name' => 'Budi',
            'customer_phone' => '08123',
            'party_size' => 3,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => '19:00',
        ])->assertSessionHasErrors('reserved_time');

        // Pindah meja & jam yang tidak bentrok -> berhasil; diri sendiri tidak dianggap bentrok.
        $this->actingAs($kasir)->put(route('reservations.update', $reservation), [
            'dining_table_id' => $table->id,
            'customer_name' => 'Budi Update',
            'customer_phone' => '08999',
            'party_size' => 3,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => '19:15',
            'note' => 'Ubah jam',
        ])->assertRedirect(route('reservations.index', ['date' => today()->toDateString()]))
            ->assertSessionHasNoErrors();

        $reservation->refresh();
        $this->assertSame('Budi Update', $reservation->customer_name);
        $this->assertSame(3, $reservation->party_size);
        $this->assertSame('19:15', $reservation->reserved_at->format('H:i'));
        $this->assertSame('Ubah jam', $reservation->note);

        // Setelah duduk tidak bisa diubah lagi.
        $reservation->update(['status' => TableReservation::STATUS_SEATED]);

        $this->actingAs($kasir)->put(route('reservations.update', $reservation), [
            'dining_table_id' => $table->id,
            'customer_name' => 'Coba Ubah',
            'party_size' => 3,
            'reserved_date' => today()->toDateString(),
            'reserved_time' => '19:15',
        ])->assertSessionHas('error');

        $this->assertSame('Budi Update', $reservation->fresh()->customer_name);
    }

    public function test_seating_a_reservation_marks_it_seated_and_prefills_the_cashier_screen(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');
        $reservation = $this->makeReservation($table, ['customer_name' => 'Budi']);

        $this->actingAs($kasir)->post(route('reservations.seat', $reservation))
            ->assertRedirect(route('kasir', ['table' => '5', 'customer' => 'Budi']));

        $reservation->refresh();
        $this->assertSame(TableReservation::STATUS_SEATED, $reservation->status);
        $this->assertNotNull($reservation->seated_at);

        // Layar kasir menerima prefill meja & nama pelanggan.
        $this->actingAs($kasir)->get(route('kasir', ['table' => '5', 'customer' => 'Budi']))
            ->assertOk()
            ->assertViewHas('prefill', fn ($prefill) => $prefill['table_number'] === '5' && $prefill['customer_name'] === 'Budi');

        // Meja tidak dikenal diabaikan.
        $this->actingAs($kasir)->get(route('kasir', ['table' => '99', 'customer' => 'Budi']))
            ->assertOk()
            ->assertViewHas('prefill', fn ($prefill) => $prefill['table_number'] === null && $prefill['customer_name'] === 'Budi');

        // Tidak bisa didudukkan dua kali.
        $this->actingAs($kasir)->post(route('reservations.seat', $reservation))
            ->assertSessionHas('error');
        $this->assertSame(TableReservation::STATUS_SEATED, $reservation->fresh()->status);
    }

    public function test_reservation_cannot_be_seated_when_table_is_inactive(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');
        $reservation = $this->makeReservation($table);
        $table->update(['is_active' => false]);

        $this->actingAs($kasir)->post(route('reservations.seat', $reservation))
            ->assertSessionHas('error');

        $this->assertSame(TableReservation::STATUS_BOOKED, $reservation->fresh()->status);
    }

    public function test_reservation_can_be_completed_after_seating_and_cancelled_only_before_seating(): void
    {
        $kasir = User::factory()->create();
        $table = $this->makeTable('5');
        $reservation = $this->makeReservation($table);

        // Dipesan -> belum bisa diselesaikan.
        $this->actingAs($kasir)->post(route('reservations.complete', $reservation))
            ->assertSessionHas('error');

        // Dipesan -> bisa dibatalkan.
        $cancelTarget = $this->makeReservation($table, [
            'customer_name' => 'Batal',
            'reserved_at' => today()->setTime(21, 0),
        ]);
        $this->actingAs($kasir)->post(route('reservations.cancel', $cancelTarget))
            ->assertSessionHas('success');
        $this->assertSame(TableReservation::STATUS_CANCELLED, $cancelTarget->fresh()->status);

        // Sudah duduk -> selesai, tapi tidak bisa dibatalkan.
        $reservation->update(['status' => TableReservation::STATUS_SEATED, 'seated_at' => now()]);

        $this->actingAs($kasir)->post(route('reservations.cancel', $reservation))
            ->assertSessionHas('error');
        $this->assertSame(TableReservation::STATUS_SEATED, $reservation->fresh()->status);

        $this->actingAs($kasir)->post(route('reservations.complete', $reservation))
            ->assertSessionHas('success');
        $this->assertSame(TableReservation::STATUS_DONE, $reservation->fresh()->status);
    }

    public function test_table_with_active_reservation_cannot_be_renamed_or_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $table = $this->makeTable('5');
        $reservation = $this->makeReservation($table);

        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => '7',
            'capacity' => 4,
            'is_active' => 1,
        ])->assertSessionHas('error');

        $this->assertSame('5', $table->fresh()->number);

        $this->actingAs($admin)->delete(route('tables.destroy', $table))
            ->assertSessionHas('error');

        $this->assertNotNull($table->fresh());

        // Setelah reservasi selesai/dibatalkan, meja bisa diubah & dihapus.
        $reservation->update(['status' => TableReservation::STATUS_CANCELLED]);

        $this->actingAs($admin)->put(route('tables.update', $table), [
            'number' => '7',
            'capacity' => 4,
            'is_active' => 1,
        ])->assertSessionHas('success');

        $this->assertSame('7', $table->fresh()->number);
    }

    public function test_reservation_index_filters_by_date_and_status(): void
    {
        $admin = User::factory()->admin()->create();
        $table = $this->makeTable('5');
        $this->makeReservation($table, [
            'customer_name' => 'Hari Ini',
            'reserved_at' => today()->setTime(19, 0),
        ]);
        $tomorrow = $this->makeReservation($table, [
            'customer_name' => 'Besok',
            'reserved_at' => Carbon::tomorrow()->setTime(19, 0),
        ]);
        $tomorrow->update(['status' => TableReservation::STATUS_SEATED]);

        $this->actingAs($admin)->get(route('reservations.index'))
            ->assertOk()
            ->assertSee('Hari Ini')
            ->assertDontSee('Besok');

        $this->actingAs($admin)->get(route('reservations.index', ['date' => Carbon::tomorrow()->toDateString()]))
            ->assertOk()
            ->assertSee('Besok')
            ->assertDontSee('Hari Ini');

        $this->actingAs($admin)->get(route('reservations.index', [
            'date' => Carbon::tomorrow()->toDateString(),
            'status' => TableReservation::STATUS_BOOKED,
        ]))->assertOk()->assertDontSee('Besok');
    }
}
