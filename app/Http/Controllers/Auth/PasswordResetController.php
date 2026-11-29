<?php

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * «نسيت كلمة السر»: رابط بالبريد صالح 60 دقيقة (config auth.passwords.users.expire).
 * بدونه كان التاجر الذي ينسى كلمته يفقد حسابه ونقاطه ومحتواه — لا طريق آخر للعودة.
 */
class PasswordResetController
{
    public function create()
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);
        $request->validate(['email' => ['required', 'email']]);

        try {
            $status = Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            // خادم البريد غير مضبوط أو رفض الإرسال: رسالة واضحة بدل صفحة 500، والخطأ في السجل
            report($e);

            throw ValidationException::withMessages([
                'email' => 'تعذّر إرسال البريد الآن. حاول بعد قليل أو تواصل مع الدعم.',
            ]);
        }

        // الرد نفسه وُجد الحساب أم لا: لا نكشف أي بريد مسجّل عندنا
        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages(['email' => 'أُرسل رابط قبل قليل. انتظر دقيقة ثم أعد المحاولة.']);
        }

        return back()->with('status', 'إن كان البريد مسجّلاً لدينا فسيصلك رابط تعيين كلمة السر خلال دقائق. راجع مجلد الرسائل غير المرغوبة إن تأخر.');
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request)
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $request->only('email', 'password', 'token'),
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'رابط التعيين غير صالح أو انتهت مدته. اطلب رابطاً جديداً.',
            ]);
        }

        // الجلسات الأخرى تبقى بكلمة السر القديمة حتى تنتهي؛ هذه تبدأ نظيفة
        Auth::logout();

        return redirect()->route('login')->with('status', 'تغيّرت كلمة السر. سجّل دخولك بها الآن.');
    }
}
