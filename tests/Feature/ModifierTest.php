<?php

namespace Tests\Feature;

use App\Models\DiningTable;
use App\Models\KitchenTicketItem;
use App\Models\ModifierGroup;
use App\Models\OpenBill;
use App\Models\Product;
use App\Models\TransactionItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModifierTest extends TestCase
{
    use RefreshDatabase;

    private Product $kopi;

    private ModifierGroup $size;

    private ModifierGroup $topping;

    protected function setUp(): void
    {
        parent::setUp();

        $this->kopi = Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 20,
            'stock_alert' => 2,
            'is_active' => true,
        ]);

        $this->size = ModifierGroup::factory()->required()->withOptions([['Regular', 0], ['Large', 5000]])->create(['name' => 'Ukuran']);
        $this->topping = ModifierGroup::factory()->multiple()->withOptions([['Extra Shot', 6000], ['Oat Milk', 7000]])->create(['name' => 'Tambahan']);
        $this->kopi->modifierGroups()->attach([$this->size->id, $this->topping->id]);
    }

    private function option(ModifierGroup $group, string $name): int
    {
        return $group->modifiers()->where('name', $name)->value('id');
    }

    public function test_sale_price_includes_modifiers_and_snapshot_is_stored(): void
    {
        $large = $this->option($this->size, 'Large');
        $shot = $this->option($this->topping, 'Extra Shot');
        $oat = $this->option($this->topping, 'Oat Milk');

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $this->kopi->id, 'qty' => 2, 'modifier_ids' => [$large, $shot, $oat]]],
            'cash' => 100000,
        ])
            ->assertOk()
            ->assertJsonPath('items.0.price', 36000)
            ->assertJsonPath('total', 72000);

        $item = TransactionItem::sole();
        $this->assertSame(36000, (int) $item->price);
        $this->assertSame(9000, (int) $item->cost);
        $this->assertSame(['Large', 'Extra Shot', 'Oat Milk'], collect($item->modifiers)->pluck('name')->all());
        $this->assertSame('Ukuran', $item->modifiers[0]['group']);
        $this->assertSame(18, $this->kopi->fresh()->stock);

        $kitchenItem = KitchenTicketItem::sole();
        $this->assertSame(['Large', 'Extra Shot', 'Oat Milk'], collect($kitchenItem->modifiers)->pluck('name')->all());
    }

    public function test_same_product_with_different_modifiers_stays_on_separate_lines(): void
    {
        $regular = $this->option($this->size, 'Regular');
        $large = $this->option($this->size, 'Large');

        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [
                ['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$regular]],
                ['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$large]],
                ['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$large]],
            ],
            'cash' => 100000,
        ])->assertOk()->assertJsonPath('total', 18000 + 23000 * 2);

        $this->assertSame([1, 2], TransactionItem::orderBy('price')->pluck('qty')->all());
    }

    public function test_required_group_must_be_chosen(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [['product_id' => $this->kopi->id, 'qty' => 1]],
            'cash' => 50000,
        ])->assertStatus(422)->assertJsonPath('message', 'Pilih Ukuran untuk Kopi Susu.');

        $this->assertSame(0, TransactionItem::count());
    }

    public function test_single_choice_group_rejects_two_options(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('kasir.store'), [
            'items' => [[
                'product_id' => $this->kopi->id,
                'qty' => 1,
                'modifier_ids' => [$this->option($this->size, 'Regular'), $this->option($this->size, 'Large')],
            ]],
            'cash' => 50000,
        ])->assertStatus(422);
    }

    public function test_modifier_of_another_product_or_inactive_option_is_rejected(): void
    {
        $foreign = ModifierGroup::factory()->withOptions([['Pedas', 1000]])->create();
        $inactiveLarge = $this->option($this->size, 'Large');
        $this->size->modifiers()->whereKey($inactiveLarge)->update(['is_active' => false]);
        $user = User::factory()->create();

        foreach ([$foreign->modifiers()->value('id'), $inactiveLarge] as $badId) {
            $this->actingAs($user)->postJson(route('kasir.store'), [
                'items' => [['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$this->option($this->size, 'Regular'), $badId]]],
                'cash' => 50000,
            ])->assertStatus(422);
        }
    }

    public function test_open_bill_keeps_modifiers_and_price(): void
    {
        $large = $this->option($this->size, 'Large');

        $this->actingAs(User::factory()->create())->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'takeaway',
            'items' => [['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$large]]],
        ])
            ->assertOk()
            ->assertJsonPath('open_bill.items.0.price', 23000)
            ->assertJsonPath('open_bill.items.0.modifier_ids', [$large])
            ->assertJsonPath('open_bill.items.0.modifiers', 'Large (+Rp 5.000)')
            ->assertJsonPath('open_bill.total', 23000);
    }

    public function test_self_order_requires_and_stores_modifiers(): void
    {
        $table = DiningTable::create(['number' => '7', 'is_active' => true]);

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $this->kopi->id, 'qty' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('items');

        $this->postJson(route('self-order.store', $table->public_token), [
            'items' => [['product_id' => $this->kopi->id, 'qty' => 1, 'modifier_ids' => [$this->option($this->size, 'Large')]]],
        ])->assertOk()->assertJsonPath('open_bill.total', 23000);

        $this->assertSame('Large', OpenBill::sole()->items->sole()->modifiers[0]['name']);
    }

    public function test_kasir_screen_exposes_modifier_groups(): void
    {
        $this->actingAs(User::factory()->create())->get(route('kasir'))
            ->assertOk()
            ->assertSee('Extra Shot');
    }

    public function test_admin_can_create_group_with_options_and_products(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('modifier-groups.store'), [
            'name' => 'Level Pedas',
            'is_multiple' => 0,
            'is_required' => 1,
            'is_active' => 1,
            'options' => [
                ['name' => 'Sedang', 'price' => 0, 'is_active' => 1],
                ['name' => 'Extra Pedas', 'price' => 2000, 'is_active' => 1],
            ],
            'product_ids' => [$this->kopi->id],
        ])->assertRedirect(route('modifier-groups.index'));

        $group = ModifierGroup::where('name', 'Level Pedas')->sole();
        $this->assertTrue($group->is_required);
        $this->assertSame(['Sedang', 'Extra Pedas'], $group->modifiers->pluck('name')->all());
        $this->assertTrue($this->kopi->modifierGroups()->whereKey($group->id)->exists());
    }

    public function test_updating_group_syncs_options(): void
    {
        $admin = User::factory()->admin()->create();
        $regular = $this->option($this->size, 'Regular');

        $this->actingAs($admin)->put(route('modifier-groups.update', $this->size), [
            'name' => 'Ukuran Gelas',
            'is_required' => 1,
            'is_active' => 1,
            'options' => [
                ['id' => $regular, 'name' => 'Reguler', 'price' => 0, 'is_active' => 1],
                ['name' => 'Jumbo', 'price' => 9000, 'is_active' => 1],
            ],
            'product_ids' => [$this->kopi->id],
        ])->assertRedirect(route('modifier-groups.index'));

        $this->size->refresh();
        $this->assertSame('Ukuran Gelas', $this->size->name);
        $this->assertSame(['Reguler', 'Jumbo'], $this->size->modifiers->pluck('name')->all());
        $this->assertSame($regular, $this->size->modifiers->first()->id);
    }

    public function test_kasir_cannot_manage_groups(): void
    {
        $this->actingAs(User::factory()->create())->get(route('modifier-groups.index'))->assertForbidden();
    }
}
