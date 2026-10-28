<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    private function merchant(string $email = 'merchant@example.com'): User
    {
        return User::create(['name' => 'تاجر', 'email' => $email, 'password' => 'secret123']);
    }

    public function test_login_is_case_insensitive_on_email(): void
    {
        $this->merchant();

        $this->post('/login', ['email' => '  Merchant@Example.COM ', 'password' => 'secret123'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_register_stores_a_lowercase_email_and_rejects_a_case_variant_duplicate(): void
    {
        $payload = ['name' => 'تاجر', 'password' => 'secret123', 'terms' => '1'];

        $this->post('/register', $payload + ['email' => 'New@Example.com'])
            ->assertRedirect(route('brand.profile'));
        $this->assertDatabaseHas('users', ['email' => 'new@example.com']);

        auth()->logout();

        $this->post('/register', $payload + ['email' => 'NEW@example.com'])
            ->assertSessionHasErrors('email');
    }

    public function test_login_locks_out_after_five_wrong_passwords(): void
    {
        $this->merchant();
        RateLimiter::clear('merchant@example.com|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'merchant@example.com', 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'بيانات الدخول غير صحيحة.']);
        }

        // السادسة ترفض حتى بكلمة السر الصحيحة
        $this->post('/login', ['email' => 'merchant@example.com', 'password' => 'secret123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_successful_login_resets_the_attempt_counter(): void
    {
        $this->merchant();
        RateLimiter::clear('merchant@example.com|127.0.0.1');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => 'merchant@example.com', 'password' => 'wrong']);
        }
        $this->post('/login', ['email' => 'merchant@example.com', 'password' => 'secret123'])
            ->assertRedirect(route('dashboard'));

        $this->assertSame(0, RateLimiter::attempts('merchant@example.com|127.0.0.1'));
    }

    public function test_guest_is_sent_to_login_and_returns_to_the_intended_page(): void
    {
        $this->merchant();

        $this->get('/products')->assertRedirect(route('login'));

        $this->post('/login', ['email' => 'merchant@example.com', 'password' => 'secret123'])
            ->assertRedirect(url('/products'));
    }

    public function test_expired_session_on_a_fetch_request_gets_401_not_a_login_page(): void
    {
        $this->getJson('/api/jobs/00000000-0000-0000-0000-000000000000')->assertUnauthorized();
    }

    public function test_signed_in_users_are_kept_out_of_the_guest_pages(): void
    {
        $this->actingAs($this->merchant());

        $this->get('/login')->assertRedirect();
        $this->get('/register')->assertRedirect();
    }

    public function test_logout_ends_the_session_and_returns_to_login(): void
    {
        $this->actingAs($this->merchant())
            ->post('/logout')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
