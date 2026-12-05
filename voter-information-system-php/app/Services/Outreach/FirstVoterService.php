<?php

namespace App\Services\Outreach;

use App\Models\Voter;
use App\Support\ShortLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** First-time voters: WhatsApp click-to-chat with the greeting text and a short link to the voter's own greeting letter. */
class FirstVoterService
{
    /** Numbers (last 10 digits) that opted out of WhatsApp. */
    public static function blocked(): array
    {
        if (!Schema::hasTable('message_optouts')) return [];
        return array_flip(DB::table('message_optouts')->where(fn ($q) => $q->whereNull('channel')->orWhereIn('channel', ['WHATSAPP', 'ALL']))->pluck('mobile')->all());
    }

    public static function token(int $voterId): string
    {
        return ShortLink::make('fv', ShortLink::day() + max(1, (int) config('voters.outreach.birthday_link_days', 10)), $voterId);
    }

    public static function fromToken(string $t): ?int
    {
        return ShortLink::read('fv', $t)[0] ?? null;
    }

    /** wa.me link with the message (Admin > Settings) and the letter link, or null (no valid mobile, refused contact, opted out). */
    public static function whatsapp(Voter $v, array $blocked = []): ?string
    {
        $n = BirthdayService::waNumber($v->mobile);
        if (!$n || $v->consent_contact === 'N' || isset($blocked[substr($n, 2)])) return null;
        $link = ShortLink::url('/f/' . self::token($v->id));
        $text = strtr((string) config('voters.outreach.first_voter_whatsapp'), ['{name}' => $v->name_local ?: $v->name, '{age}' => (string) $v->age,
            '{booth}' => (string) $v->booth_no, '{from}' => BirthdayService::sender(), '{link}' => $link]);
        if (!str_contains($text, $link)) $text .= "\n" . $link;
        return 'https://wa.me/' . $n . '?text=' . rawurlencode($text);
    }
}
