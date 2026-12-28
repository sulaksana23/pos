<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/kasir')->assertRedirect(route('login'));
        $this->get('/products')->assertRedirect(route('login'));
    }

    public function test_first_registered_user_becomes_superadmin(): void
    {
        $this->post('/register', [
            'name' => 'Pemilik',
            'email' => 'owner@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertSame(User::ROLE_SUPERADMIN, User::where('email', 'owner@example.com')->value('role'));
    }

    public function test_registration_is_closed_once_users_exist(): void
    {
        User::factory()->create();

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Penyusup',
            'email' => 'intruder@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'intruder@example.com']);
    }

    public function test_login_is_rate_limited(): void
    {
        $user = User::factory()->create();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertStatus(429);
    }

    public function test_user_can_register_and_is_logged_in_as_kasir(): void
    {
        config(['pos.allow_registration' => true]);
        User::factory()->create();

        $response = $this->post('/register', [
            'name' => 'Kasir Baru',
            'email' => 'kasir@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', 'kasir@example.com')->firstOrFail();
        $this->assertSame(User::ROLE_KASIR, $user->role);
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'kasir@example.com',
            'password' => 'password123',
        ]);

        $this->post('/login', [
            'email' => 'kasir@example.com',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'kasir@example.com',
            'password' => 'password123',
        ]);

        $this->post('/login', [
            'email' => 'kasir@example.com',
            'password' => 'salah-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
