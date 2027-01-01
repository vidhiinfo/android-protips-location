<?php

use App\Models\Lookup;
use App\Models\Setting;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (! function_exists('fmt_date')) {
    function fmt_date(mixed $d): string
    {
        if (! $d) {
            return '';
        }
        $d = $d instanceof CarbonInterface ? $d : Carbon::parse($d);

        return $d->format(setting('date_format', 'd M Y'));
    }
}

if (! function_exists('fmt_datetime')) {
    function fmt_datetime(mixed $d): string
    {
        if (! $d) {
            return '';
        }
        $d = $d instanceof CarbonInterface ? $d : Carbon::parse($d);

        return $d->format(setting('datetime_format', 'd M Y, h:i A'));
    }
}

if (! function_exists('lookup_label')) {
    function lookup_label(string $group, ?string $value): string
    {
        return Lookup::label($group, $value);
    }
}

if (! function_exists('render_template')) {
    /** Replace {placeholders} in an admin-configured message template. */
    function render_template(string $template, array $vars): string
    {
        $vars += ['signature' => setting('greeting_signature'), 'org' => setting('org_name')];

        return strtr($template, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }
}

if (! function_exists('leader_designations')) {
    /** Leader's designation lines (one per line in Settings). */
    function leader_designations(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) setting('leader_designation', '')))));
    }
}

if (! function_exists('branding_image_url')) {
    /** Public URL of an uploaded branding image ("logo" or "leader"), or null. Works without `php artisan storage:link`. */
    function branding_image_url(string $type): ?string
    {
        $path = setting(['leader' => 'leader_photo_path', 'login-bg' => 'login_bg_path'][$type] ?? 'logo_path');

        if (! $path && $type === 'logo') {
            return asset('images/bjp-logo.png').'?v=1'; // built-in BJP logo when none is uploaded
        }

        return $path ? route('branding.image', $type).'?v='.substr(md5((string) $path), 0, 8) : null;
    }
}

if (! function_exists('inr')) {
    /** Indian rupee format: ₹5,00,00,000 — or short form ₹5.00 Cr / ₹12.50 L. */
    function inr(mixed $amount, bool $short = false): string
    {
        if ($amount === null || $amount === '') {
            return '—';
        }
        $n = (float) $amount;
        if ($short && abs($n) >= 10000000) {
            return '₹'.number_format($n / 10000000, 2).' Cr';
        }
        if ($short && abs($n) >= 100000) {
            return '₹'.number_format($n / 100000, 2).' L';
        }
        $neg = $n < 0;
        $whole = (string) (int) round(abs($n));
        $last3 = substr($whole, -3);
        $rest = substr($whole, 0, -3);
        $grouped = $rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest).','.$last3 : $last3;

        return ($neg ? '-' : '').'₹'.$grouped;
    }
}

if (! function_exists('highlight_terms')) {
    /** Escape text and wrap search words in <mark>; with $around, return a short snippet around the first match. */
    function highlight_terms(?string $text, array $words, ?int $around = null): string
    {
        $text = (string) $text;
        if ($around !== null && $text !== '') {
            $pos = null;
            foreach ($words as $w) {
                $p = mb_stripos($text, $w);
                if ($p !== false && ($pos === null || $p < $pos)) {
                    $pos = $p;
                }
            }
            $start = max(0, ($pos ?? 0) - (int) ($around / 3));
            $snippet = mb_substr($text, $start, $around);
            $text = ($start > 0 ? '… ' : '').$snippet.($start + $around < mb_strlen($text) ? ' …' : '');
        }
        $html = e($text);
        foreach ($words as $w) {
            $html = preg_replace('/('.preg_quote(e($w), '/').')/iu', '<mark>$1</mark>', $html);
        }

        return $html;
    }
}

if (! function_exists('wa_link')) {
    /** wa.me click-to-chat link; assumes Indian numbers when no country code is given. */
    function wa_link(?string $mobile, string $text = ''): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $mobile);
        if (strlen($digits) < 10) {
            return null;
        }
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }

        return 'https://wa.me/'.$digits.($text !== '' ? '?text='.rawurlencode($text) : '');
    }
}

if (! function_exists('login_highlights')) {
    /** OBC highlights for the login screens (Settings → Branding, one per line, "Title | detail"); built-in list when blank. */
    function login_highlights(): array
    {
        $lines = collect(preg_split('/\r\n|\r|\n/', (string) setting('login_highlights')))->map('trim')->filter()
            ->map(fn ($l) => array_map('trim', explode('|', $l, 2)) + [1 => ''])->values()->all();

        return $lines ?: [
            ['संवैधानिक दर्जा', 'राष्ट्रीय पिछड़ा वर्ग आयोग को संवैधानिक दर्जा — 102वाँ संविधान संशोधन, 2018'],
            ['राज्यों का अधिकार', 'राज्यों को अपनी OBC सूची बनाने का अधिकार — 105वाँ संविधान संशोधन, 2021'],
            ['चिकित्सा शिक्षा', 'मेडिकल प्रवेश (NEET) के अखिल भारतीय कोटे में 27% OBC आरक्षण, 2021'],
            ['पीएम विश्वकर्मा', 'पारंपरिक कारीगरों व शिल्पकारों के सम्मान और सहायता की योजना, 2023'],
            ['सामाजिक न्याय', 'सबका साथ, सबका विकास, सबका विश्वास, सबका प्रयास'],
        ];
    }
}

if (! function_exists('facebook_links')) {
    /**
     * Facebook pages from Settings → General → Social media: one per line, "Name | https://facebook.com/page"
     * or just the address. Returns [['name' => ..., 'url' => ..., 'handle' => ...], ...]; invalid lines are skipped.
     */
    function facebook_links(?string $raw = null): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) ($raw ?? setting('facebook_links'))) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            [$name, $url] = str_contains($line, '|') ? array_map('trim', explode('|', $line, 2)) : ['', $line];
            if (! preg_match('#^https?://#i', $url)) {
                $url = 'https://'.$url;
            }
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if (! in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'fb.com', 'www.fb.com', 'fb.me'], true)) {
                continue;
            }
            $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
            parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
            // Keep only profile.php?id=…; drop Facebook's tracking (rdid, share_url, mibextid, …).
            $query = str_contains($path, 'profile.php') && isset($params['id']) ? 'id='.preg_replace('/\D/', '', (string) $params['id']) : '';
            // A link to one post/photo/video of a page → the page itself (facebook.com/<page>/posts/… → facebook.com/<page>).
            if (preg_match('#^([^/]+)/(posts|videos|photos|reels?|events|about|community|mentions|groups)(/|$)#i', $path, $m) && $m[1] !== 'share') {
                $path = $m[1];
            }
            if ($path === '' && $query === '') {
                continue;
            }
            $target = ltrim($path.($query !== '' ? '?'.$query : ''), '/');
            $php = str_contains($path, '.php') || $path === 'share' || str_starts_with($path, 'share/');
            $out[] = [
                'name' => $name !== '' ? $name : ($php ? 'Facebook page' : ucwords(str_replace(['-', '_', '.'], ' ', basename($path)))),
                'url' => 'https://www.facebook.com/'.$target,
                'handle' => 'facebook.com/'.$target,
                // Facebook's posts box needs the page's own address; share links and profile.php don't work in it.
                'embeddable' => ! $php,
            ];
        }

        return $out;
    }
}

if (! function_exists('facebook_invalid_lines')) {
    /** Lines of the Facebook setting that are not a facebook.com page address (to show a validation error). */
    function facebook_invalid_lines(?string $raw): array
    {
        return collect(preg_split('/\r\n|\r|\n/', (string) $raw))->map('trim')->filter()
            ->reject(fn ($l) => facebook_links($l) !== [])->values()->all();
    }
}
