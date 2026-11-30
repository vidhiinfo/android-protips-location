<?php

namespace App\Support;

/**
 * Short, tamper-proof links for letters opened from WhatsApp without login (birthday letter, festival card):
 * 8-letter check code + 2-letter expiry day + the ids in base 62, joined by "-", e.g. "uiMi6GGy5X5BAN".
 * The check code is a keyed hash of the kind and the rest (app key), so a changed id or date is refused.
 */
class ShortLink
{
    private const B62 = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
    private const EPOCH = 1767225600;   // 1 January 2026: 2 base-62 letters of days last until about 2036

    /** Today (the site's local date) as a day number. */
    public static function day(): int { return self::dayOf(now()->format('Y-m-d')); }

    /** Day number of a date (Y-m-d). */
    public static function dayOf(string $date): int { return intdiv((int) strtotime($date . ' 00:00:00 UTC') - self::EPOCH, 86400); }

    /** @param int $expires last valid day number */
    public static function make(string $kind, int $expires, int ...$ids): string
    {
        $tail = str_pad(self::b62(max(0, $expires)), 2, '0', STR_PAD_LEFT) . implode('-', array_map([self::class, 'b62'], $ids));
        return self::check($kind, $tail) . $tail;
    }

    /** The ids of a valid, unexpired link of this kind (exactly $count of them), or null. */
    public static function read(string $kind, string $t, int $count = 1): ?array
    {
        if (!preg_match('/^([A-Za-z0-9_-]{8})([0-9A-Za-z]{2})([0-9A-Za-z]{1,8}(?:-[0-9A-Za-z]{1,8})*)$/', $t, $m)) return null;
        if (!hash_equals(self::check($kind, $m[2] . $m[3]), $m[1])) return null;
        if (self::un62($m[2]) < self::day()) return null;
        $ids = array_map([self::class, 'un62'], explode('-', $m[3]));
        return count($ids) === $count ? $ids : null;
    }

    /** The link without "https://": WhatsApp still makes it a link, and it stays short. */
    public static function url(string $path): string { return preg_replace('#^https://#', '', url($path)); }

    private static function check(string $kind, string $s): string
    {
        return substr(rtrim(strtr(base64_encode(hash_hmac('sha256', $kind . '|' . $s, (string) config('app.key'), true)), '+/', '-_'), '='), 0, 8);
    }

    private static function b62(int $n): string
    {
        $s = ''; do { $s = self::B62[$n % 62] . $s; $n = intdiv($n, 62); } while ($n > 0); return $s;
    }

    private static function un62(string $s): int
    {
        $n = 0; foreach (str_split($s) as $c) $n = $n * 62 + strpos(self::B62, $c); return $n;
    }
}
