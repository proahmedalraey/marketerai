{{--
    صفحات الأخطاء بالعربية. مستقلة عمداً: لا @vite ولا قاعدة بيانات ولا جلسة،
    فصفحة 500 لا تسقط هي أيضاً حين يكون العطل في أي منها، وصفحة 503 تظهر أثناء النشر
    (php artisan down) قبل أن تكتمل الأصول.
--}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') | {{ config('marketing.name', config('app.name')) }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700&display=swap">
    <style>
        :root { --bg: #fffbeb; --card: #ffffff; --ink: #1f2937; --muted: #6b7280; --primary: #ea580c; --primary-hover: #c2410c; --ring: #f3f4f6; }
        @media (prefers-color-scheme: dark) {
            :root { --bg: #1c1917; --card: #262220; --ink: #f5f5f4; --muted: #a8a29e; --ring: #3a3431; }
        }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px;
               background: var(--bg); color: var(--ink); font-family: 'Cairo', system-ui, -apple-system, 'Segoe UI', Tahoma, sans-serif; }
        main { width: 100%; max-width: 440px; background: var(--card); border-radius: 24px; padding: 40px 28px; text-align: center;
               box-shadow: 0 20px 40px -20px rgba(180, 83, 9, .25); border: 1px solid var(--ring); }
        .code { font-size: 56px; font-weight: 700; line-height: 1; color: var(--primary); letter-spacing: 2px; }
        h1 { margin: 16px 0 8px; font-size: 22px; font-weight: 700; }
        p { margin: 0; color: var(--muted); font-size: 15px; line-height: 1.8; }
        .actions { margin-top: 28px; display: flex; flex-wrap: wrap; gap: 10px; justify-content: center; }
        a.btn { display: inline-block; padding: 12px 22px; border-radius: 12px; font-weight: 600; font-size: 15px; text-decoration: none; }
        a.primary { background: var(--primary); color: #fff; }
        a.primary:hover { background: var(--primary-hover); }
        a.ghost { color: var(--ink); border: 1px solid var(--ring); }
    </style>
</head>
<body>
<main>
    <div class="code">@yield('code')</div>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <div class="actions">
        @hasSection('actions')
            @yield('actions')
        @else
            <a class="btn primary" href="{{ url('/dashboard') }}">لوحة التحكم</a>
            <a class="btn ghost" href="{{ url('/') }}">الصفحة الرئيسية</a>
        @endif
    </div>
</main>
</body>
</html>
