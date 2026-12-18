<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_cashier_account(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Kasir Baru',
            'email' => 'kasir.baru@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'kasir',
            'active' => '1',
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'kasir.baru@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_KASIR, $user->role);
        $this->assertTrue($user->isActive());

        // Password baru bisa dipakai login (keluar dulu dari sesi admin).
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'kasir.baru@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_can_update_role_and_deactivate_user(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create(['name' => 'Kasir Lama']);

        $this->actingAs($admin)->put(route('users.update', $kasir), [
            'name' => 'Kasir Diubah',
            'email' => $kasir->email,
            'role' => 'admin',
            'active' => '0',
        ])->assertRedirect(route('users.index'));

        $kasir->refresh();
        $this->assertSame('Kasir Diubah', $kasir->name);
        $this->assertSame(User::ROLE_ADMIN, $kasir->role);
        $this->assertFalse($kasir->isActive());
    }

    public function test_deactivated_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'nonaktif@example.com',
            'password' => 'password123',
            'active' => false,
        ]);

        $this->post('/login', [
            'email' => 'nonaktif@example.com',
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_deactivated_while_logged_in_is_logged_out_on_next_request(): void
    {
        $user = User::factory()->create(['active' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['active' => false]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_kasir_cannot_manage_users(): void
    {
        $kasir = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($kasir)->get(route('users.index'))->assertForbidden();
        $this->actingAs($kasir)->get(route('users.create'))->assertForbidden();
        $this->actingAs($kasir)->post(route('users.store'), [])->assertForbidden();
        $this->actingAs($kasir)->get(route('users.edit', $other))->assertForbidden();
        $this->actingAs($kasir)->put(route('users.update', $other), [])->assertForbidden();
        $this->actingAs($kasir)->delete(route('users.destroy', $other))->assertForbidden();
    }

    public function test_admin_cannot_demote_or_deactivate_self(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'kasir',
            'active' => '1',
        ])->assertSessionHasErrors('role');

        $this->actingAs($admin)->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'admin',
            'active' => '0',
        ])->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_ADMIN, $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->isActive());
    }

    public function test_admin_cannot_delete_self_or_user_with_transactions(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();

        $this->actingAs($admin)->delete(route('users.destroy', $admin))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error');

        $product = Product::create([
            'sku' => 'SKU-1',
            'name' => 'Kopi',
            'price' => 10000,
            'cost' => 5000,
            'stock' => 5,
        ]);

        $transaction = Transaction::create([
            'receipt_no' => 'TRX-TEST-0001',
            'user_id' => $kasir->id,
            'total' => 10000,
            'cash' => 10000,
            'change' => 0,
        ]);
        $transaction->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Kopi',
            'price' => 10000,
            'cost' => 5000,
            'qty' => 1,
            'subtotal' => 10000,
        ]);

        $this->actingAs($admin)->delete(route('users.destroy', $kasir))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $kasir->id]);
        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_admin_can_delete_user_without_transactions(): void
    {
        $admin = User::factory()->admin()->create();
        $kasir = User::factory()->create();

        $this->actingAs($admin)->delete(route('users.destroy', $kasir))
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $kasir->id]);
    }

    public function test_user_list_can_be_searched_and_filtered(): void
    {
        $admin = User::factory()->admin()->create(['name' => 'Pemilik Toko']);
        User::factory()->create(['name' => 'Kasir Satu']);
        User::factory()->create(['name' => 'Kasir Dua']);

        $this->actingAs($admin)->get(route('users.index', ['q' => 'Kasir Satu']))
            ->assertOk()
            ->assertSee('Kasir Satu')
            ->assertDontSee('Kasir Dua');

        $this->actingAs($admin)->get(route('users.index', ['role' => 'admin']))
            ->assertOk()
            ->assertSee('Pemilik Toko')
            ->assertDontSee('Kasir Satu');
    }
}
