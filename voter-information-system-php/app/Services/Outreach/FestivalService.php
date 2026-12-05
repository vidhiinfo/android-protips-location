<?php

namespace App\Services\Outreach;

use App\Models\Festival;
use App\Models\Voter;
use App\Services\Auth\CurrentUser;
use App\Services\Notify\Notifier;
use App\Services\Reports\AnalyticsService;
use App\Services\Voters\VoterService;
use App\Support\Area;
use App\Support\ShortLink;
use App\Support\Text;
use Illuminate\Support\Facades\DB;

/**
 * Festival greetings, one card per house: houses of a booth or ward (voters with the same house no.), each addressed
 * to the head of the house (oldest man, else oldest member) "and family", with a WhatsApp button that opens the chat
 * with the wish and a short link to that house's card. A bell reminder comes a few days before each festival.
 */
class FestivalService
{
    public const WHO = ['all', 'notO', 'S'];   // everyone, all except opponents, supporters only
    public const MAX_HOUSES = 600;              // per list / PDF: choose a booth or a ward
    private const VOTER_LIMIT = 8000;

    /** Active festivals, the coming ones first (by date), then past ones. */
    public function festivals()
    {
        if (!Festival::available()) return collect();
        $today = now()->format('Y-m-d');
        return Festival::where('active', true)->get()->sortBy(fn ($f) => [$f->fest_date && $f->fest_date->format('Y-m-d') >= $today ? 0 : 1, $f->fest_date?->format('Y-m-d') ?? '9999'])->values();
    }

    /** The house key expression (indexed column when the upgrade has run); a voter with no house no. is a house alone. */
    private static function keySql(string $p = ''): string
    {
        $k = VoterService::hasHouseKey() ? $p . 'house_key' : str_replace('house_no', $p . 'house_no', Text::HOUSE_KEY_SQL);
        return "case when coalesce($k, '') <> '' then $k else " . (DB::connection()->getDriverName() === 'sqlite' ? "'#' || {$p}id" : "concat('#', {$p}id)") . ' end';
    }

    private function base(?int $a, ?int $ward, ?int $booth, string $who)
    {
        $q = Area::apply(Voter::query())->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))
            ->when($a, fn ($x) => $x->where('assembly_no', $a))->when($ward, fn ($x) => $x->where('ward_no', $ward))->when($booth, fn ($x) => $x->where('booth_no', $booth));
        if ($who === 'S') $q->whereRaw(AnalyticsService::SENTIMENT_SQL . " = 'S'");
        elseif ($who === 'notO') $q->whereRaw(AnalyticsService::SENTIMENT_SQL . " <> 'O'");
        return $q;
    }

    /** Houses and houses with a mobile number, per booth: [booth_no => ['houses' => n, 'withMobile' => n]]. */
    public function summary(?int $a, ?int $ward, ?int $booth, string $who): array
    {
        $k = self::keySql();
        $mob = "case when length(coalesce(mobile, '')) >= 10 and coalesce(consent_contact, '') <> 'N' then $k end";
        $out = [];
        foreach ($this->base($a, $ward, $booth, $who)->toBase()->selectRaw("assembly_no, booth_no, count(distinct $k) as houses, count(distinct $mob) as mob")
                     ->groupBy('assembly_no', 'booth_no')->orderBy('assembly_no')->orderBy('booth_no')->get() as $r) {
            $out[] = ['assembly' => (int) $r->assembly_no, 'booth' => (int) $r->booth_no, 'houses' => (int) $r->houses, 'withMobile' => (int) $r->mob];
        }
        return $out;
    }

    /**
     * The houses (at most MAX_HOUSES), in booth and serial order. Each: ['head' => Voter, 'members' => Voter[], 'mobile' => voter
     * whose mobile is used for WhatsApp or null]. $more is set when there were more houses than shown.
     */
    public function houses(?int $a, ?int $ward, ?int $booth, string $who, ?bool &$more = null): array
    {
        $rows = $this->base($a, $ward, $booth, $who)->selectRaw('voters.*, ' . self::keySql() . ' as hk')
            ->orderBy('assembly_no')->orderBy('booth_no')->orderBy('serial_no')->limit(self::VOTER_LIMIT)->get();
        $groups = [];
        foreach ($rows as $v) $groups[$v->assembly_no . '|' . $v->booth_no . '|' . $v->hk][] = $v;
        $more = count($groups) > self::MAX_HOUSES || $rows->count() >= self::VOTER_LIMIT;
        $blocked = self::blocked($rows->all());
        $houses = [];
        foreach (array_slice($groups, 0, self::MAX_HOUSES) as $members) $houses[] = self::house($members, $blocked);
        return $houses;
    }

    /** One house from its members: head first. */
    public static function house(array $members, array $blocked = []): array
    {
        $key = fn ($v) => [strtoupper((string) $v->gender) === 'MALE', (int) $v->age, -(int) $v->serial_no];   // men first, then oldest, then first serial
        usort($members, fn ($x, $y) => $key($y) <=> $key($x));
        $head = $members[0];
        $mobile = null;
        foreach ($members as $m) {
            $n = BirthdayService::waNumber($m->mobile);
            if ($n && $m->consent_contact !== 'N' && !isset($blocked[substr($n, 2)])) { $mobile = $m; break; }
        }
        return ['head' => $head, 'members' => $members, 'mobile' => $mobile];
    }

    /** Numbers that opted out of WhatsApp (last 10 digits). */
    public static function blocked(array $voters): array
    {
        return BirthdayService::blocked(array_map(fn ($v) => ['voter' => $v], $voters));
    }

    /** "श्री रमेश कुमार एवं परिवार" */
    public static function addressee(Voter $head): string
    {
        return (strtoupper((string) $head->gender) === 'FEMALE' ? 'श्रीमती ' : 'श्री ') . ($head->name_local ?: $head->name) . ' एवं परिवार';
    }

    /** Short link token for a house's card: festival + head voter; works until a week after the festival. */
    public static function token(Festival $f, Voter $head): string
    {
        $until = $f->fest_date ? ShortLink::dayOf($f->fest_date->format('Y-m-d')) + 7 : ShortLink::day() + 10;
        return ShortLink::make('fest', max($until, ShortLink::day() + 1), $f->id, $head->id);
    }

    /** [Festival, house] for a valid token, or null. */
    public function fromToken(string $t): ?array
    {
        [$fid, $vid] = ShortLink::read('fest', $t, 2) ?? [null, null];
        $f = $fid ? Festival::find($fid) : null;
        $head = $vid ? Voter::where('id', $vid)->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))->first() : null;
        if (!$f || !$head) return null;
        return [$f, self::houseOf($head)];
    }

    /** The house of a voter (same booth and house no.), head first. */
    public static function houseOf(Voter $v): array
    {
        $members = Voter::where('assembly_no', $v->assembly_no)->where('booth_no', $v->booth_no)->where(fn ($w) => $w->where('deleted', false)->orWhereNull('deleted'))
            ->whereRaw(self::keySql() . ' = ?', [Voter::query()->whereKey($v->id)->selectRaw(self::keySql() . ' as k')->value('k')])->get()->all();
        return self::house($members ?: [$v]);
    }

    /** WhatsApp click-to-chat link for a house, or null (no usable mobile). */
    public static function whatsapp(Festival $f, array $house): ?string
    {
        $m = $house['mobile'];
        if (!$m) return null;
        $link = ShortLink::url('/g/' . self::token($f, $house['head']));
        $text = strtr((string) config('voters.outreach.festival_whatsapp'), ['{name}' => self::addressee($house['head']), '{festival}' => $f->name_local ?: $f->name,
            '{from}' => BirthdayService::sender(), '{link}' => $link]);
        if (!str_contains($text, $link)) $text .= "\n" . $link;
        return 'https://wa.me/' . BirthdayService::waNumber($m->mobile) . '?text=' . rawurlencode($text);
    }

    /**
     * Bell reminder: for each active festival in the next N days (Admin > Settings, 0 = off), once per login, with the number
     * of houses in their area. Checked once a day per session.
     */
    public function remind(CurrentUser $me): void
    {
        $days = (int) config('voters.outreach.festival_bell_days', 7);
        if ($days <= 0 || !Festival::available() || !Notifier::enabled() || !$me->can('REPORT_VIEW')) return;
        $u = (string) $me->username();
        $today = now()->format('Y-m-d');
        if ($u === '' || session('fest_bell') === $today) return;
        session(['fest_bell' => $today]);
        try {
            $coming = Festival::where('active', true)->whereBetween('fest_date', [$today, now()->addDays($days)->format('Y-m-d')])->orderBy('fest_date')->get();
            foreach ($coming as $f) {
                $url = '/festivals?festival=' . $f->id . '&d=' . $f->fest_date->format('Y-m-d');
                if (DB::table('notifications')->where('username', $u)->where('kind', 'FESTIVAL')->where('url', $url)->exists()) continue;
                $s = $this->summary($me->restrict(null), null, null, 'all');
                $houses = array_sum(array_column($s, 'houses'));
                if (!$houses) continue;
                app(Notifier::class)->send([$u], 'FESTIVAL', t('fest.bell', $f->label(), $f->fest_date->format('d-m-Y'), number_format($houses), number_format(array_sum(array_column($s, 'withMobile')))),
                    t('fest.bellBody'), $url);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
