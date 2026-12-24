<?php

namespace Tests\Feature;

use App\Events\KitchenTicketsChanged;
use App\Events\SelfOrderStatusChanged;
use App\Models\DiningTable;
use App\Models\KitchenTicket;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class RealtimeBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(): Product
    {
        return Product::create([
            'sku' => 'KP-001',
            'name' => 'Kopi Susu',
            'category' => 'Minuman',
            'price' => 18000,
            'cost' => 9000,
            'stock' => 10,
            'stock_alert' => 3,
            'is_active' => true,
        ]);
    }

    public function test_kasir_sale_broadcasts_kitchen_ticket_created_on_private_kitchen_channel(): void
    {
        Event::fake([KitchenTicketsChanged::class, SelfOrderStatusChanged::class]);

        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'takeaway',
        ])->assertOk();

        $ticket = KitchenTicket::firstOrFail();

        Event::assertDispatched(KitchenTicketsChanged::class, function (KitchenTicketsChanged $event) use ($ticket): bool {
            return $event->action === 'created'
                && $event->ticketIds === [$ticket->id]
                && $event->broadcastOn()[0]->name === 'private-kitchen'
                && $event->broadcastWith() === ['action' => 'created', 'ticket_ids' => [$ticket->id]];
        });
        Event::assertNotDispatched(SelfOrderStatusChanged::class);
    }

    public function test_status_change_broadcasts_to_kitchen_and_self_order_channel_of_the_table(): void
    {
        $user = User::factory()->create();
        $table = DiningTable::create(['number' => '5', 'capacity' => 4, 'is_active' => true]);
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.open-bills.store'), [
            'order_type' => 'dine_in',
            'table_number' => '5',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        $ticket = KitchenTicket::firstOrFail();

        Event::fake([KitchenTicketsChanged::class, SelfOrderStatusChanged::class]);

        $this->actingAs($user)->postJson(route('kitchen.status', $ticket), ['status' => KitchenTicket::STATUS_COOKING])
            ->assertOk();

        Event::assertDispatched(KitchenTicketsChanged::class, fn (KitchenTicketsChanged $event): bool => $event->action === 'status'
            && $event->ticketIds === [$ticket->id]);
        Event::assertDispatched(SelfOrderStatusChanged::class, fn (SelfOrderStatusChanged $event): bool => $event->broadcastOn()[0]->name === 'self-order.'.$table->public_token);
    }

    public function test_qr_order_broadcasts_on_public_channel_named_from_table_token(): void
    {
        Event::fake([KitchenTicketsChanged::class, SelfOrderStatusChanged::class]);

        $table = DiningTable::create(['number' => '7', 'capacity' => 4, 'is_active' => true]);
        $product = $this->makeProduct();

        $this->postJson(route('self-order.store', $table->public_token), [
            'customer_name' => 'Budi',
            'items' => [['product_id' => $product->id, 'qty' => 1]],
        ])->assertOk();

        Event::assertDispatched(KitchenTicketsChanged::class, fn (KitchenTicketsChanged $event): bool => $event->action === 'created');
        Event::assertDispatched(SelfOrderStatusChanged::class, function (SelfOrderStatusChanged $event) use ($table): bool {
            $channel = $event->broadcastOn()[0];

            return $channel->name === 'self-order.'.$table->public_token && ! str_starts_with($channel->name, 'private-');
        });
    }

    public function test_requests_succeed_when_broadcast_server_is_unreachable(): void
    {
        $this->useReverbDriver();

        $user = User::factory()->create();
        $product = $this->makeProduct();

        $this->actingAs($user)->postJson(route('kasir.store'), [
            'items' => [['product_id' => $product->id, 'qty' => 1]],
            'cash' => 20000,
            'order_type' => 'takeaway',
        ])->assertOk();

        $this->assertSame(1, KitchenTicket::count());
    }

    public function test_kitchen_channel_authorization_rejects_guests_and_accepts_active_users(): void
    {
        $this->useReverbDriver();

        $payload = ['channel_name' => 'private-kitchen', 'socket_id' => '1234.5678'];

        $this->post('/broadcasting/auth', $payload)->assertForbidden();

        $this->actingAs(User::factory()->create())
            ->post('/broadcasting/auth', $payload)
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    /**
     * Pakai driver Reverb dengan server yang tidak berjalan, lalu daftarkan ulang kanal.
     */
    private function useReverbDriver(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 1,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        Broadcast::forgetDrivers();
        require base_path('routes/channels.php');
    }
}
