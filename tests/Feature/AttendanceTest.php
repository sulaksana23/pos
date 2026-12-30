<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_clock_in_once_and_out(): void
    {
        [$ani, $budi] = User::factory()->count(2)->create();
        $this->travelTo('2026-12-26 01:00:00');
        $this->actingAs($ani)->post(route('attendances.store'))->assertRedirect(route('attendances.index'));
        $this->post(route('attendances.store'));
        $entry = Attendance::sole();

        $this->travelTo('2026-12-26 09:30:00');
        $this->get(route('attendances.index'))->assertOk()->assertSee('8 j 30 m')->assertSee('masih bekerja');
        $this->actingAs($budi)->put(route('attendances.update', $entry))->assertForbidden();
        $this->get(route('attendances.index'))->assertDontSee('8 j 30 m');

        $this->actingAs($ani)->put(route('attendances.update', $entry))->assertRedirect();
        $this->travelTo('2026-12-26 10:00:00');
        $this->put(route('attendances.update', $entry));
        $this->assertSame(510, $entry->refresh()->minutes());

        $this->actingAs(User::factory()->admin()->create())->get(route('attendances.index'))->assertSee($ani->name)->assertSee('8 j 30 m');
    }

    public function test_opening_a_shift_clocks_in(): void
    {
        $ani = User::factory()->create();
        $this->actingAs($ani)->post(route('shifts.store'), ['opening_cash' => 0])->assertSessionHasNoErrors();
        $this->assertNotNull(Attendance::openFor($ani->id));
    }
}
