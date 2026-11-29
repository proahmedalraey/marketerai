<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/** رسالة «نسيت كلمة السر» بالعربية — الافتراضية من Laravel إنجليزية. */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return (new MailMessage)
            ->subject('تعيين كلمة السر — '.config('app.name'))
            ->greeting('مرحباً '.$notifiable->name)
            ->line('وصلنا طلب لتعيين كلمة سر جديدة لحسابك.')
            ->action('تعيين كلمة السر', $this->resetUrl($notifiable))
            ->line("الرابط صالح {$minutes} دقيقة.")
            ->line('إن لم تطلب ذلك فتجاهل هذه الرسالة: كلمة سرك الحالية لم تتغير.')
            ->salutation('فريق '.config('app.name'));
    }
}
