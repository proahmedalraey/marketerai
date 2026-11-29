<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function merchant(): User
    {
        return User::create(['name' => 'تاجر', 'email' => 'merchant@example.com', 'password' => 'secret123']);
    }

    public function test_login_page_links_to_the_reset_page_which_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee(route('password.request'));
        $this->get('/forgot-password')->assertOk()->assertSee('أرسل رابط التعيين');
    }

    public function test_requesting_a_link_mails_an_arabic_reset_notification(): void
    {
        Notification::fake();
        $user = $this->merchant();

        $this->post('/forgot-password', ['email' => ' Merchant@Example.com '])
            ->assertSessionHas('status');

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_contains($mail->subject, 'تعيين كلمة السر')
                && str_contains($mail->actionUrl, '/reset-password/');
        });
    }

    public function test_an_unknown_email_gets_the_same_answer_and_no_mail(): void
    {
        Notification::fake();

        $this->post('/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHas('status')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_a_valid_token_sets_the_new_password(): void
    {
        Notification::fake();
        $user = $this->merchant();

        $this->post('/forgot-password', ['email' => $user->email]);

        $token = null;
        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($n) use (&$token) {
            $token = $n->token;

            return true;
        });

        $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))->assertOk();

        $this->post('/reset-password', [
            'token' => $token, 'email' => $user->email, 'password' => 'brand-new-pass',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_a_forged_token_changes_nothing(): void
    {
        $user = $this->merchant();

        $this->post('/reset-password', [
            'token' => 'forged', 'email' => $user->email, 'password' => 'brand-new-pass',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('secret123', $user->fresh()->password));
    }
}
