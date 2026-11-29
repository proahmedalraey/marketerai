<?php

use App\Models\Brand;
use App\Models\User;
use App\Services\Credits\CreditService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// منح صلاحية إدارة المنصة (إعدادات الذكاء الاصطناعي) — أو سحبها بـ --revoke
Artisan::command('platform:admin {email} {--revoke}', function (string $email) {
    $user = User::where('email', $email)->first();

    if (! $user) {
        $this->error("لا يوجد مستخدم بالبريد {$email}");

        return 1;
    }

    $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();
    $this->info($user->is_admin ? "{$email} أصبح مديراً للمنصة." : "سُحبت صلاحية الإدارة من {$email}.");
})->purpose('منح أو سحب صلاحية إدارة المنصة');

// تجديد حصة النقاط لكل براند انتهت دورته
Schedule::call(function (CreditService $credits) {
    Brand::whereNotNull('credits_reset_at')
        ->where('credits_reset_at', '<=', now())
        ->chunkById(100, function ($brands) use ($credits) {
            foreach ($brands as $brand) {
                $credits->grantMonthlyAllowance($brand);
            }
        });
})->hourly()->name('credits:renew')->withoutOverlapping();

// مهام التوليد العالقة (عامل طابور متوقف) تُنهى وتُرجع نقاطها بدل حجزها بلا نهاية
Schedule::command('ai:reap-stuck-jobs')->everyFiveMinutes()->withoutOverlapping();

// عامل الطابور على الاستضافة المشتركة (لا Supervisor ولا عملية دائمة): يُطلق كل دقيقة من المجدول،
// فيكفي الإنتاجَ سطر cron واحد لـ schedule:run. كان سطران منفصلان في hPanel ولم يعمل أيٌّ منهما:
// 23 مهمة بقيت «في الانتظار» من 2026-10-14 حتى تدقيق 2026-11-29، وحاصد المهام العالقة لم يمسها.
// withoutOverlapping: مهمة استيراد قد تتجاوز الدقيقة، فلا يبدأ عامل ثانٍ فوق الأول (القفل يسقط بعد 15 دقيقة).
// في التطوير queue:listen من README، لا هذا.
Schedule::command('queue:work --queue=content,media,default --stop-when-empty --tries=2 --timeout=600 --max-time=50')
    ->everyMinute()
    ->environments('production')
    ->withoutOverlapping(15)
    ->runInBackground()
    ->name('queue:work');

// التعليقات الصوتية غير المحفوظة تُحذف بعد مدة الاحتفاظ (config/voiceover.php)
Schedule::command('voiceover:prune')->dailyAt('03:30')->withoutOverlapping();
