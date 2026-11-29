<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** ما أضافه تدقيق جاهزية النشر (2026-11-29). */
class DeployHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_response_carries_the_security_headers(): void
    {
        $this->get('/login')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('Strict-Transport-Security');   // ليست بيئة إنتاج
    }

    public function test_hsts_is_sent_in_production_over_https(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://veonasa.com']);

        $this->get('/up')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_error_pages_are_arabic(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('الصفحة غير موجودة');
    }

    public function test_the_demo_seeder_does_nothing_in_production(): void
    {
        $this->app['env'] = 'production';

        // مباشرة لا عبر db:seed: الأمر يطلب تأكيداً تفاعلياً في الإنتاج
        app(DatabaseSeeder::class)->run();

        $this->assertDatabaseMissing('users', ['email' => 'demo@marketer.test']);
    }

    public function test_a_mail_failure_on_reset_shows_a_message_not_a_500(): void
    {
        User::create(['name' => 'تاجر', 'email' => 'm@example.com', 'password' => 'secret123']);
        Password::shouldReceive('sendResetLink')->andThrow(new \RuntimeException('SMTP down'));

        $this->post('/forgot-password', ['email' => 'm@example.com'])
            ->assertSessionHasErrors('email');
    }
}
