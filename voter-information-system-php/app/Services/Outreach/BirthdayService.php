<?php

namespace App\Services\Outreach;

use App\Models\Voter;
use App\Services\Auth\CurrentUser;
use App\Services\Notify\Notifier;
use App\Support\Area;
use Illuminate\Support\Facades\DB;

/** Voters whose birthday falls in a period (today, tomorrow, the next 7 days, a date or a month), for the list and the letters. */
class BirthdayService
{
    public const PERIODS = ['ahead', 'today', 'tomorrow', 'week', 'month', 'date'];
    public const MAX = 1000;

    /** The day/month pairs a period covers, and a label for it. */
    public function days(string $period, ?string $date = null, ?int $month = null): array
    {
        $today = new \DateTimeImmutable('today');
        switch ($period) {
            case 'ahead':   // the 7 days starting N days from today (Admin > Settings), so letters reach voters in time
                $n = max(0, (int) config('voters.outreach.birthday_days_ahead', 7));
                $d = []; for ($i = 0; $i < 7; $i++) $d[] = $today->modify('+' . ($n + $i) . ' day');
                return [$d, $d[0]->format('d-m') . ' – ' . $d[6]->format('d-m-Y')];
            case 'tomorrow': return [[$today->modify('+1 day')], $today->modify('+1 day')->format('d-m-Y')];
            case 'week':   // the 7 days from a date (default today)
                $x = $date ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : null;
                $x = $x ?: $today;
                $d = []; for ($i = 0; $i < 7; $i++) $d[] = $x->modify("+$i day"); return [$d, $x->format('d-m') . ' – ' . $x->modify('+6 day')->format('d-m-Y')];
            case 'month': $m = $month ?: (int) $today->format('n'); return [['month' => $m], t('bday.monthName.' . $m)];
            case 'date':
                $x = $date ? \DateTimeImmutable::createFromFormat('!Y-m-d', $date) : null;
                $x = $x ?: $today; return [[$x], $x->format('d-m-Y')];
            default: return [[$today], $today->format('d-m-Y')];
        }
    }

    /**
     * Matching voters (alive, inside the login's area), in date order then booth and serial, at most MAX.
     * Each row: ['voter' => Voter, 'day' => 'dd-mm', 'age' => age they turn this time].
     */
    public function voters(?int $a, ?int $ward, ?int $booth, string $period, ?string $date = null, ?int $month = null): array
    {
        $q = $this->query($a, $ward, $booth, $period, $date, $month);
        $year = (int) date('Y');
        $rows = [];
        foreach ($q->limit(self::MAX)->get() as $v) $rows[] = self::row($v, $year);
        usort($rows, fn ($x, $y) => [$x['_k'], $x['voter']->booth_no, $x['voter']->serial_no] <=> [$y['_k'], $y['voter']->booth_no, $y['voter']->serial_no]);
        return $rows;
    }

    /** One list / letter row for a voter with a date of birth. */
    public static function row(Voter $v, ?int $year = null): array
    {
        $dob = \DateTimeImmutable::createFromInterface($v->dob);
        return ['voter' => $v, 'day' => $dob->format('d-m'), 'age' => ($year ?? (int) date('Y')) - (int) $dob->format('Y'), '_k' => $dob->format('m-d')];
    }

    /** Indian mobile number in WhatsApp form (91 + 10 digits), or null. */
    public static function waNumber(?string $mobile): ?string
    {
        return preg_match('/(?:^|\D)(?:\+?91|0)?[\s-]*([6-9]\d{9})(?:\D|$)/', preg_replace('/[\s-]+/', '', (string) $mobile), $m) ? '91' . $m[1] : null;
    }

    /** Numbers that refused contact or opted out of WhatsApp (by the last 10 digits). */
    public static function blocked(array $rows): array
    {
        $nums = array_values(array_filter(array_map(fn ($r) => ($n = self::waNumber($r['voter']->mobile)) ? substr($n, 2) : null, $rows)));
        if (!$nums || !\Illuminate\Support\Facades\Schema::hasTable('message_optouts')) return [];
        return array_flip(DB::table('message_optouts')->whereIn('mobile', $nums)->where(fn ($q) => $q->whereNull('channel')->orWhereIn('channel', ['WHATSAPP', 'ALL']))->pluck('mobile')->all());
    }

    /**
     * WhatsApp click-to-chat link: opens the chat with this voter's number, the wish already typed with a link to their
     * own letter (a signed link that works without login and stops after "link days"). The worker presses Send. Null when
     * there is no valid mobile, the voter refused contact or the number opted out.
     */
    public static function whatsapp(array $row, array $blocked = []): ?string
    {
        $v = $row['voter'];
        $n = self::waNumber($v->mobile);
        if (!$n || $v->consent_contact === 'N' || isset($blocked[substr($n, 2)])) return null;
        $days = max(1, (int) config('voters.outreach.birthday_link_days', 10));
        $link = url('/b/' . self::token($v->id, $days));
        $text = strtr((string) config('voters.outreach.birthday_whatsapp'), ['{name}' => $v->name_local ?: $v->name, '{age}' => (string) $row['age'],
            '{date}' => $row['day'] . '-' . date('Y'), '{from}' => self::sender(), '{link}' => $link]);
        if (!str_contains($text, $link)) $text .= "\n" . $link;
        return 'https://wa.me/' . $n . '?text=' . rawurlencode($text);
    }

    /**
     * Short link token for a voter's letter: voter id . expiry day . check code, e.g. "2kq.m3x.Ab3dE9gHk2".
     * The check code is a keyed hash (app key), so the link cannot be changed to open another voter or a later date.
     */
    public static function token(int $voterId, int $days): string
    {
        $id = base_convert((string) $voterId, 10, 36);
        $exp = base_convert((string) (intdiv(now()->getTimestamp(), 86400) + $days), 10, 36);
        return $id . '.' . $exp . '.' . self::check($id . '.' . $exp);
    }

    /** The voter id of a valid, unexpired token, or null. */
    public static function fromToken(string $t): ?int
    {
        if (!preg_match('/^([0-9a-z]{1,10})\.([0-9a-z]{1,6})\.([A-Za-z0-9_-]{12})$/', $t, $m)) return null;
        if (!hash_equals(self::check($m[1] . '.' . $m[2]), $m[3])) return null;
        if ((int) base_convert($m[2], 36, 10) < intdiv(now()->getTimestamp(), 86400)) return null;
        return (int) base_convert($m[1], 36, 10);
    }

    private static function check(string $s): string
    {
        return substr(rtrim(strtr(base64_encode(hash_hmac('sha256', 'bday|' . $s, (string) config('app.key'), true)), '+/', '-_'), '='), 0, 12);
    }

    /** Sender line: Admin > Settings, else the organisation, else the app name. */
    public static function sender(): string
    {
        return (string) (config('voters.outreach.birthday_from') ?: (config('voters.branding.organisation') ?: t('app.name')));
    }

    /** The voters query of a period (alive, inside the login's area). */
    private function query(?int $a, ?int $ward, ?int $booth, string $period, ?string $date = null, ?int $month = null)
    {
        [$days] = $this->days($period, $date, $month);
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $mon = $sqlite ? "cast(strftime('%m', dob) as integer)" : 'month(dob)';
        $day = $sqlite ? "cast(strftime('%d', dob) as integer)" : 'dayofmonth(dob)';
        $q = Area::apply(Voter::query())->whereNotNull('dob')->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))
            ->when($a, fn ($x) => $x->where('assembly_no', $a))->when($ward, fn ($x) => $x->where('ward_no', $ward))->when($booth, fn ($x) => $x->where('booth_no', $booth));
        if (isset($days['month'])) $q->whereRaw("$mon = ?", [$days['month']]);
        else $q->where(function ($w) use ($days, $mon, $day) {
            foreach ($days as $d) {
                $w->orWhereRaw("($mon = ? and $day = ?)", [(int) $d->format('n'), (int) $d->format('j')]);
                // 29 February birthdays are wished on 28 February in other years
                if ($d->format('m-d') === '02-28' && !checkdate(2, 29, (int) $d->format('Y'))) $w->orWhereRaw("($mon = 2 and $day = 29)");
            }
        });
        return $q;
    }

    /**
     * Birthday reminder in the bell (website and phone app), for logins that can see reports, counted in their own area.
     * weekly: once a week (first visit from Monday), the birthdays of the 7 days starting "days ahead" after that Monday;
     * daily: once a day, the birthdays on the day "days ahead" from today. Checked once a day per session, no cron needed.
     */
    public function remind(CurrentUser $me): void
    {
        $mode = (string) config('voters.outreach.birthday_bell', 'weekly');
        if (!in_array($mode, ['weekly', 'daily'], true) || !Notifier::enabled() || !$me->can('REPORT_VIEW')) return;
        $u = (string) $me->username();
        $today = new \DateTimeImmutable('today');
        if ($u === '' || session('bday_bell') === $mode . $today->format('Y-m-d')) return;
        session(['bday_bell' => $mode . $today->format('Y-m-d')]);
        try {
            $from = $mode === 'weekly' ? $today->modify('monday this week') : $today;
            if (DB::table('notifications')->where('username', $u)->where('kind', 'BIRTHDAY')->where('created_at', '>=', $from->format('Y-m-d 00:00:00'))->exists()) return;
            $n = max(0, (int) config('voters.outreach.birthday_days_ahead', 7));
            $start = $from->modify("+$n day")->format('Y-m-d');
            $period = $mode === 'weekly' ? 'week' : 'date';
            $count = $this->query($me->restrict(null), null, null, $period, $start)->count();
            if (!$count) return;
            [, $label] = $this->days($period, $start);
            app(Notifier::class)->send([$u], 'BIRTHDAY', t('bday.bell', $count, $label), t('bday.bellBody'), '/birthdays?period=' . $period . '&date=' . $start);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** The letter text with the voter's details filled in: {name} {age} {date} {booth} {assembly}. */
    public static function fill(string $text, Voter $v, int $age, string $day): string
    {
        return strtr($text, ['{name}' => $v->name_local ?: $v->name, '{age}' => (string) $age, '{date}' => $day,
            '{booth}' => (string) $v->booth_no, '{assembly}' => (string) ($v->assembly_name ?: $v->assembly_no)]);
    }
}
