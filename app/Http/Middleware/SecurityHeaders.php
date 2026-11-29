<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * رؤوس الحماية الأساسية — الاستضافة المشتركة لا تضيف منها شيئاً (فُحص veonasa.com 2026-11-29).
 *
 * - X-Frame-Options: صفحة داخل إطار موقع آخر = نقرات مخدوعة (clickjacking) على «حذف» و«توليد».
 * - nosniff: صورة يرفعها تاجر لا يفسّرها المتصفح سكربتاً.
 * - HSTS في الإنتاج حين APP_URL ‏https: بلا includeSubDomains، فالنطاقات الفرعية ليست كلها لنا.
 *
 * لا CSP صارمة هنا: Alpine يحتاج unsafe-eval، وسياسة ناقصة تكسر الواجهة بصمت.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()', false);

        // لا isSecure(): خلف CDN الاستضافة يصل الطلب للتطبيق أحياناً http، والموقع https فقط
        if (app()->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000', false);
        }

        // رقم إصدار PHP دليل لمن يبحث عن ثغرة إصدار بعينه
        $headers->remove('X-Powered-By');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        return $response;
    }
}
