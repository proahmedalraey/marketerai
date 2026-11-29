<?php

namespace App\Services\Import\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * كل طلب خارجي برابط يكتبه المستخدم يمر من هنا: الاستيراد، وتعبئة الهوية من المتجر،
 * وتنزيل صورة المنتج المرجعية في توليد الصور.
 *
 * السبب الأمني: الرابط يكتبه المستخدم، والخادم هو من يفتحه.
 * بلا حارس يصير هذا طلباً مزوّراً من الخادم (SSRF) يقرأ خدمات الشبكة
 * الداخلية أو بيانات اعتماد السحابة على 169.254.169.254.
 *
 * الحارس يفحص كل قفزة تحويل (لا يترك Guzzle يتبعها وحده)، ويثبّت العنوان
 * المفحوص في الاتصال نفسه فلا يغيّره خادم DNS بين الفحص والطلب.
 */
class Fetcher
{
    public const USER_AGENT = 'MarketerAiBot/1.0 (+product import; respects robots)';

    /**
     * Guzzle لا يرسل Accept افتراضياً، وجدران الحماية (Cloudflare أمام متاجر سلة وغيرها)
     * ترد 403 بصفحة تحدٍّ على أي طلب بلا Accept — فيظهر للمستخدم «تعذّرت قراءة الصفحة»
     * والصفحة تفتح عنده في المتصفح بلا مشكلة. الهوية تبقى صريحة: بوت باسمنا لا متصفح منتحل.
     */
    protected const DEFAULT_HEADERS = [
        'User-Agent' => self::USER_AGENT,
        'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language' => 'ar,en;q=0.8',
    ];

    protected const TIMEOUT = 12;

    protected const MAX_BYTES = 3_000_000;

    protected const MAX_REDIRECTS = 4;

    /** صورة المنتج المرجعية: أكبر من صفحة HTML، ومهلة أطول لـCDN بطيء */
    public const IMAGE_TIMEOUT = 60;

    protected const IMAGE_MAX_BYTES = 20_000_000;

    /**
     * نتيجة الفحص لكل مضيف داخل الطلب الواحد.
     * مسح متجر يفتح مئات الصفحات على المضيف نفسه، وبلا ذاكرة
     * يصير لكل صفحة استعلام DNS مستقل.
     *
     * @var array<string, bool>
     */
    protected array $hostChecks = [];

    /**
     * العنوان الذي فُحص لكل مضيف — يُثبَّت في الطلب (CURLOPT_RESOLVE)، وإلا حلّ cURL
     * الاسم من جديد فأجابه خادم DNS معادٍ هذه المرة بعنوان داخلي.
     *
     * @var array<string, string|null>
     */
    protected array $pinnedIps = [];

    /** نطاقات لا يجوز للخادم أن يفتحها مهما كتب المستخدم. */
    protected const BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.168.0.0/16', '198.18.0.0/15', '224.0.0.0/4',
        '240.0.0.0/4',
    ];

    public function get(string $url, array $headers = []): ?string
    {
        // الرابط الأول الداخلي خطأ يراه المستخدم؛ تحويل لاحق إلى داخلي مجرد صفحة لا تُقرأ
        $url = $this->assertPublicUrl($url);

        try {
            $response = $this->send($url, array_merge(self::DEFAULT_HEADERS, $headers), self::TIMEOUT);
        } catch (\Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $body = $response->body();

        return strlen($body) > self::MAX_BYTES ? substr($body, 0, self::MAX_BYTES) : $body;
    }

    public function getJson(string $url): ?array
    {
        $body = $this->get($url, ['Accept' => 'application/json']);

        if (blank($body)) {
            return null;
        }

        $data = json_decode($body, true);

        return is_array($data) ? $data : null;
    }

    /**
     * تنزيل ملف (صورة منتج مرجعية) من رابط كتبه التاجر أو استورده — بالحارس نفسه.
     *
     * @throws RuntimeException إن كان الرابط أو أحد تحويلاته داخلياً أو الملف أكبر من المسموح
     * @throws ConnectionException
     */
    public function download(string $url, int $timeout = self::IMAGE_TIMEOUT): Response
    {
        $response = $this->send($url, ['User-Agent' => self::USER_AGENT, 'Accept' => 'image/*,*/*;q=0.8'], $timeout);

        if (strlen($response->body()) > self::IMAGE_MAX_BYTES) {
            throw new RuntimeException('الملف أكبر من المسموح.');
        }

        return $response;
    }

    /**
     * محتوى صورة مرجعية: رابط http(s) عبر الحارس، أو ملف محلي على قرص الوسائط — لا غيرهما.
     * (ftp:// وphar:// وأمثالها كانت تصل file_get_contents مباشرة)
     *
     * @throws RuntimeException
     * @throws ConnectionException
     */
    public function readReference(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            $response = $this->download($path);

            if ($response->failed()) {
                throw new RuntimeException('تعذّر تنزيل الصورة المرجعية (HTTP '.$response->status().').');
            }

            return $response->body();
        }

        if (str_contains($path, '://')) {
            throw new RuntimeException('مسار الصورة المرجعية غير مقبول.');
        }

        $contents = @file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException('تعذّرت قراءة الصورة المرجعية.');
        }

        return $contents;
    }

    /**
     * يطبّع ما يكتبه المستخدم إلى أصل صالح: يضيف https، ويحذف المسار والاستعلام.
     */
    public function normalizeStoreUrl(string $input): string
    {
        $input = trim($input);

        if (! Str::startsWith($input, ['http://', 'https://'])) {
            $input = 'https://'.ltrim($input, '/');
        }

        $parts = parse_url($input);

        if (empty($parts['host'])) {
            throw new RuntimeException('الرابط غير صالح.');
        }

        $scheme = $parts['scheme'] ?? 'https';

        return $scheme.'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    /**
     * @throws RuntimeException إن كان الرابط داخلياً أو بمخطط غير مدعوم
     */
    public function assertPublicUrl(string $url): string
    {
        $parts = parse_url($url);

        if (! $parts || empty($parts['host']) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            throw new RuntimeException('نقبل روابط http أو https فقط.');
        }

        // [::1] يصل من parse_url بأقواسه
        $host = strtolower(trim($parts['host'], '[]'));

        // اسم مضيف بلا نقطة = خدمة داخلية على الشبكة نفسها (عنوان IPv6 الحرفي يُفحص بعنوانه)
        if (! filter_var($host, FILTER_VALIDATE_IP)
            && (! str_contains($host, '.') || Str::endsWith($host, ['.local', '.internal', '.localhost']))) {
            throw new RuntimeException('لا يمكن فتح عنوان داخلي.');
        }

        if (! array_key_exists($host, $this->hostChecks)) {
            $ips = $this->resolve($host);
            $this->hostChecks[$host] = collect($ips)->every(fn (string $ip) => ! $this->isBlocked($ip));
            $this->pinnedIps[$host] = $ips[0] ?? null;
        }

        if (! $this->hostChecks[$host]) {
            throw new RuntimeException('لا يمكن فتح عنوان داخلي.');
        }

        return $url;
    }

    /**
     * يرسل GET ويتبع التحويلات بنفسه: Guzzle يتبعها دون أن يسألنا، فيصير «متجر» يرد
     * 302 إلى 169.254.169.254 طريقاً لبيانات اعتماد الخادم. كل قفزة تمر بالفحص.
     */
    protected function send(string $url, array $headers, int $timeout): Response
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $url = $this->assertPublicUrl($url);

            $response = Http::withHeaders($headers)
                ->timeout($timeout)
                ->connectTimeout(6)
                ->withOptions(['allow_redirects' => false] + $this->pinOptions($url))
                ->get($url);

            $location = trim((string) $response->header('Location'));

            if (! $response->redirect() || $location === '') {
                return $response;
            }

            $url = $this->absoluteUrl($location, $url);
        }

        throw new RuntimeException('تحويلات كثيرة.');
    }

    /** @return array<string, mixed> */
    protected function pinOptions(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        $ip = $this->pinnedIps[$host] ?? null;

        if ($ip === null || filter_var($host, FILTER_VALIDATE_IP) || ! defined('CURLOPT_RESOLVE')) {
            return [];
        }

        $port = $parts['port'] ?? (strtolower($parts['scheme'] ?? 'https') === 'http' ? 80 : 443);
        $address = str_contains($ip, ':') ? '['.$ip.']' : $ip;

        return ['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$address}"]]];
    }

    protected function absoluteUrl(string $location, string $base): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;   // مطلق — ومخطط غير http يرفضه assertPublicUrl في القفزة التالية
        }

        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }

        $origin = $scheme.'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $path = $parts['path'] ?? '/';
        $dir = substr($path, 0, (int) strrpos($path, '/') + 1) ?: '/';

        return $origin.$dir.$location;
    }

    /** @return array<int, string> */
    protected function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];

        $ips = collect($records)
            ->map(fn ($record) => $record['ip'] ?? $record['ipv6'] ?? null)
            ->filter()
            ->values()
            ->all();

        // بعض الخوادم ترجع dns_get_record فارغاً والاسم يُحلّ عادياً: لا نترك cURL يحلّه بلا فحص
        return $ips ?: (@gethostbynamel($host) ?: []);
    }

    protected function isBlocked(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $packed = inet_pton($ip);

            // IPv4 مضمَّن في IPv6 يصل العنوان نفسه، فيُفحص كـIPv4:
            // ::ffff:a.b.c.d و::a.b.c.d (و:: و::1 هنا = 0.0.0.0 و0.0.0.1 ضمن 0.0.0.0/8)،
            // وNAT64 ‏64:ff9b::/96، و6to4 ‏2002::/16
            if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")
                || str_starts_with($packed, str_repeat("\0", 12))
                || str_starts_with($packed, "\x00\x64\xff\x9b".str_repeat("\0", 8))) {
                return $this->isBlocked(inet_ntop(substr($packed, 12)));
            }

            if (str_starts_with($packed, "\x20\x02")) {
                return $this->isBlocked(inet_ntop(substr($packed, 2, 4)));
            }

            $first = ord($packed[0]);
            $second = ord($packed[1]);

            // fc00::/7 محلية فريدة، fe80::/10 رابطة، ff00::/8 بث متعدد
            return ($first & 0xFE) === 0xFC
                || ($first === 0xFE && ($second & 0xC0) === 0x80)
                || $first === 0xFF;
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return true;
        }

        foreach (self::BLOCKED_RANGES as $range) {
            [$subnet, $bits] = explode('/', $range);

            $mask = -1 << (32 - (int) $bits);

            if ((ip2long($ip) & $mask) === (ip2long($subnet) & $mask)) {
                return true;
            }
        }

        return false;
    }
}
