<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockCount;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockCountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_blind_count_is_approved_on_top_of_sales_made_meanwhile(): void
    {
        [$staff, $admin] = [User::factory()->create(), User::factory()->admin()->create()];
        $rice = Product::create(['sku' => 'BR', 'name' => 'Beras', 'price' => 10000, 'cost' => 8000, 'stock' => 987, 'is_active' => true]);

        $this->actingAs($staff)->post(route('stock-counts.store'), ['note' => 'Akhir bulan'])->assertSessionHasNoErrors();
        $count = StockCount::sole();
        $this->post(route('stock-counts.store'))->assertSessionHasErrors('note');
        $this->post(route('stock-counts.submit', $count))->assertSessionHasErrors('count');

        $record = fn (int $counted) => $this->post(route('stock-counts.items.store', $count), ['product_id' => $rice->id, 'counted' => $counted]);
        $record(900)->assertSessionHasNoErrors();
        $record(985)->assertSessionHasNoErrors();
        $this->assertSame(1, $count->items()->count());
        $this->get(route('stock-counts.show', $count))->assertOk()->assertSee('985')->assertDontSee('987')->assertDontSee('Selisih');

        // Tiga terjual setelah dihitung; selisihnya tetap -2.
        $this->postJson(route('kasir.store'), ['items' => [['product_id' => $rice->id, 'qty' => 3]], 'cash' => 30000])->assertOk();
        $this->post(route('stock-counts.approve', $count))->assertForbidden();
        $this->actingAs($admin)->post(route('stock-counts.approve', $count))->assertSessionHasErrors('count');
        $this->actingAs($staff)->post(route('stock-counts.submit', $count))->assertSessionHasNoErrors();
        $record(1)->assertSessionHasErrors('counted');

        $this->actingAs($admin)->get(route('stock-counts.show', $count))->assertSee('987')->assertSee('Rp 16.000');
        $this->post(route('stock-counts.approve', $count))->assertSessionHasNoErrors();
        $this->post(route('stock-counts.approve', $count))->assertSessionHasErrors('count');

        $this->assertSame(982, $rice->refresh()->stock);
        $adjustment = StockAdjustment::sole();
        $this->assertSame(['stock_opname', 984, -2, 982], [$adjustment->reason, $adjustment->qty_before, $adjustment->qty_change, $adjustment->qty_after]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'stock_count.approve']);
    }

    public function test_admins_cancel_a_count_and_the_database_allows_only_one_unfinished(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->post(route('stock-counts.store'));
        $count = StockCount::sole();

        $this->delete(route('stock-counts.destroy', $count))->assertSessionHasNoErrors();
        $this->assertSame(StockCount::CANCELLED, $count->refresh()->status);
        $this->get(route('stock-counts.index'))->assertOk()->assertSee('Dibatalkan');

        StockCount::create(['user_id' => $admin->id, 'status' => StockCount::COUNTING]);
        $this->expectException(UniqueConstraintViolationException::class);
        StockCount::create(['user_id' => $admin->id, 'status' => StockCount::SUBMITTED]);
    }
}
