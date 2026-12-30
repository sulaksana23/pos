<?php

namespace Tests\Feature;

use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLabelTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_cup_gets_a_numbered_label(): void
    {
        $kasir = User::factory()->create();
        $coffee = Product::create(['sku' => 'KP', 'name' => 'Kopi', 'price' => 10000, 'cost' => 0, 'stock' => 9, 'is_active' => true]);
        $tea = Product::create(['sku' => 'TH', 'name' => 'Teh', 'price' => 5000, 'cost' => 0, 'stock' => 9, 'is_active' => true]);
        $this->actingAs($kasir)->postJson(route('kasir.store'), ['items' => [
            ['product_id' => $coffee->id, 'qty' => 2, 'note' => 'Tanpa gula'],
            ['product_id' => $tea->id, 'qty' => 1],
        ], 'cash' => 25000])->assertOk();

        foreach ([route('transactions.labels', Transaction::sole()), route('kitchen.labels', KitchenTicket::sole())] as $url) {
            $this->get($url)->assertOk()->assertSeeInOrder(['1/3', 'Kopi', 'Tanpa gula', '2/3', 'Kopi', '3/3', 'Teh'])->assertDontSee('Rp ');
        }

        $this->actingAs(User::factory()->create())->get(route('transactions.labels', Transaction::sole()))->assertForbidden();
    }
}
