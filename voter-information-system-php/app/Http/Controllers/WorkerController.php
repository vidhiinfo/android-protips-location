<?php

namespace App\Http\Controllers;

use App\Models\AppUser;
use App\Models\Election;
use App\Models\Voter;
use App\Models\Worker;
use App\Services\Voters\VoterService;
use App\Support\Text;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Party workers: who is responsible for which voters, and how far each one has got (leaderboard). */
class WorkerController extends Controller
{
    public const PANNA_SIZE = 30;

    public function __construct(private VoterService $voters) {}

    /** A voter of the user's own area, by EPIC No. */
    private function voterByEpic(string $epic): ?Voter
    {
        $v = Voter::where('epic_no', strtoupper(trim($epic)))->first();
        return $v && $this->user()->allows($v->assembly_no) && \App\Support\Area::fits($v) ? $v : null;
    }

    /** A voter's mobile, only when it is a valid 10-digit Indian number. */
    private static function cleanMobile(?string $m): ?string
    {
        $m = preg_replace('/\D/', '', (string) $m);
        if (strlen($m) === 12 && str_starts_with($m, '91')) $m = substr($m, 2);
        return preg_match('/^[6-9][0-9]{9}$/', $m) ? $m : null;
    }

        private function find(int $id): Worker
    {
        $w = Worker::find($id);
        $ab = \App\Support\Area::current()['booths'] ?? [];
        $ok = $w && ($w->assembly_no === Worker::ALL_ASSEMBLIES ? !$this->user()->scoped() : $this->user()->allows($w->assembly_no));
        abort_if(!$ok || ($ab && !in_array((int) $w->booth_no, $ab, true)), 404, t('error.notFound'));
        return $w;
    }

    /** Per worker: voters, houses, surveyed, supporters, with mobile, voted today. */
    public function stats(array $ids): array
    {
        if (!$ids) return [];
        $eid = (int) Election::where('current', true)->value('id');
        $out = [];
        foreach (Voter::whereIn('worker_id', $ids)->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))
                     ->selectRaw("worker_id, count(*) as n,
                        sum(case when (political_status is not null and political_status <> '') or (caste is not null and caste <> '') then 1 else 0 end) as surveyed,
                        sum(case when mobile is not null and mobile <> '' then 1 else 0 end) as mobile,
                        sum(case when " . \App\Services\Reports\AnalyticsService::SENTIMENT_SQL . " = 'S' then 1 else 0 end) as support,
                        sum(case when exists (select 1 from poll_marks p where p.voter_id = voters.id and p.election_id = ?) then 1 else 0 end) as voted", [$eid])
                     ->groupBy('worker_id')->get() as $r) {
            $out[$r->worker_id] = ['n' => (int) $r->n, 'surveyed' => (int) $r->surveyed, 'mobile' => (int) $r->mobile, 'support' => (int) $r->support, 'voted' => (int) $r->voted];
        }
        foreach (Voter::whereIn('worker_id', $ids)->whereNotNull('house_no')->where('house_no', '<>', '')->selectRaw('worker_id')
                     ->groupBy('worker_id', DB::raw(Text::HOUSE_KEY_SQL), DB::raw("lower(trim(coalesce(address, '')))"))->cursor() as $r) {
            $out[$r->worker_id]['houses'] = ($out[$r->worker_id]['houses'] ?? 0) + 1;
        }
        return $out;
    }

    public function index(Request $r)
    {
        $a = $this->user()->restrict($r->query('assemblyNo')) ?? array_key_first($this->voters->assemblies());
        $b = $r->query('boothNo') ? (int) $r->query('boothNo') : null;
        $role = in_array($r->query('role'), \App\Support\WorkerRoles::codes(), true) ? $r->query('role') : null;
        $ab = \App\Support\Area::current()['booths'] ?? [];
        $workers = Worker::where('assembly_no', $a)->when($ab, fn ($q) => $q->whereIn('booth_no', $ab))->when($b, fn ($q) => $q->where('booth_no', $b))->when($role, fn ($q) => $q->where('role', $role))
            ->orderByDesc('active')->orderBy('booth_no')->orderBy('name')->get();
        $stats = $this->stats($workers->pluck('id')->all());
        $sorted = $workers->sortByDesc(fn ($w) => [$w->active ? 1 : 0, ($s = $stats[$w->id] ?? null) && $s['n'] ? $s['surveyed'] / $s['n'] : -1, $s['n'] ?? 0])->values();
        $unassigned = Voter::where('assembly_no', $a)->when($b, fn ($q) => $q->where('booth_no', $b))->whereNull('worker_id')
            ->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->count();
        return view('workers.index', ['workers' => $sorted, 'stats' => $stats, 'assemblies' => $this->voters->assemblies(), 'assemblyNo' => $a,
            'booths' => $this->voters->booths($a), 'boothNo' => $b, 'role' => $role, 'unassigned' => $unassigned]);
    }

    /**
     * Voters for the worker form's search box (JSON): EPIC No. or name, within the user's area and assembly;
     * voters of the given booth first. At most 15.
     */
    public function voterSearch(Request $r)
    {
        abort_unless($this->user()->can('WORKER_MANAGE') || $this->user()->can('GRIEVANCE'), 403);
        $q = trim((string) $r->query('q'));
        if (mb_strlen($q) < 2) return response()->json([]);
        $a = $this->user()->restrict($r->query('assemblyNo'));
        $b = $r->query('boothNo') ? (int) $r->query('boothNo') : null;
        $query = \App\Support\Area::voters()->when($a, fn ($x) => $x->where('assembly_no', $a))
            ->where(fn ($x) => $x->where('deleted', false)->orWhereNull('deleted'));
        if (preg_match('/^[A-Za-z]{2,3}\d{2,}$/', $q)) $query->where('epic_no', 'like', strtoupper($q) . '%');
        else foreach (preg_split('/\s+/', $q) as $word) $query->where('name', 'like', '%' . addcslashes($word, '%_\\') . '%');
        if ($b && $r->boolean('onlyBooth')) $query->where('booth_no', $b);   // panna pramukh: a voter of that booth
        if ($b) $query->orderByRaw('case when booth_no = ? then 0 else 1 end', [$b]);
        $taken = $r->query('for') !== 'grievance' && \Illuminate\Support\Facades\Schema::hasColumn('workers', 'voter_id') ? Worker::whereNotNull('voter_id')->pluck('voter_id')->flip() : collect();
        $rows = $query->orderBy('booth_no')->orderBy('serial_no')->limit(15)
            ->get(['id', 'epic_no', 'name', 'relation_type', 'relative_name', 'gender', 'age', 'assembly_no', 'booth_no', 'serial_no', 'house_no', 'mobile', 'address', 'village_ward', 'district', 'pincode', 'ward_no']);
        return response()->json($rows->map(function ($row) use ($taken) {
            $v = (new Voter)->forceFill((array) $row);
            return ['id' => $v->id, 'epic' => $v->epic_no, 'name' => $v->name, 'relative' => $v->relationDisplay(), 'age' => $v->age, 'gender' => $v->genderLabel(),
                'assembly' => $v->assembly_no, 'booth' => $v->booth_no, 'serial' => $v->serial_no, 'house' => $v->house_no,
                'address' => trim($v->house_no . ' ' . $v->fullAddress()), 'mobile' => self::cleanMobile($v->mobile), 'taken' => isset($taken[$v->id])];
        })->values());
    }

    public function form(Request $r, ?int $id = null)
    {
        $w = $id ? $this->find($id) : new Worker(['assembly_no' => $this->user()->restrict($r->query('assemblyNo')) ?? array_key_first($this->voters->assemblies()),
            'booth_no' => $r->query('boothNo'), 'role' => in_array($r->query('role'), \App\Support\WorkerRoles::codes(true), true) ? $r->query('role') : \App\Support\WorkerRoles::defaultCode(), 'active' => true,
            'mandal_id' => $r->query('mandal') ? (int) $r->query('mandal') : null]);
        // "Make worker" on a voter's page: everything filled in from the voter list
        $linked = $w->exists && $w->voter_id ? Voter::find($w->voter_id) : null;
        if (!$w->exists && $r->query('epic') && ($v = $this->voterByEpic((string) $r->query('epic')))) {
            $w->fill(['name' => $v->name, 'mobile' => self::cleanMobile($v->mobile), 'assembly_no' => $v->assembly_no, 'booth_no' => $v->booth_no]);
            $linked = $v;
        }
        if (\App\Services\Org\OrganisationService::available()) foreach (array_keys($this->voters->assemblies()) as $x) if ($this->user()->allows($x)) \App\Services\Org\WardMandals::sync((int) $x);
        $mandals = \App\Services\Org\OrganisationService::available()
            ? \App\Models\Mandal::inUse()->where('active', true)->when($this->user()->scoped(), fn ($q) => $q->where('assembly_no', $this->user()->workAssembly()))->orderBy('assembly_no')->orderBy('name')->get()
            : collect();
        $pannaInfo = null;
        if (\App\Support\Panna::available() && $w->assembly_no && $w->booth_no) {
            $n = \App\Support\Panna::count((int) $w->assembly_no, (int) $w->booth_no);
            $taken = \App\Support\Panna::taken((int) $w->assembly_no, (int) $w->booth_no, $w->id);
            $free = array_values(array_diff(range(1, max(1, $n)), array_keys($taken)));
            $pannaInfo = ['booth' => (int) $w->booth_no, 'count' => $n, 'free' => $n ? \App\Support\Panna::format($free) : '', 'taken' => $taken,
                'max' => (int) Voter::where('assembly_no', $w->assembly_no)->where('booth_no', $w->booth_no)->max('serial_no'), 'from' => null, 'to' => null];
            if ($w->exists && !$w->pages) {   // given a serial range earlier: show it
                $r0 = Voter::where('worker_id', $w->id)->where('booth_no', $w->booth_no)->selectRaw('min(serial_no) as lo, max(serial_no) as hi')->first();
                if ($r0 && $r0->lo) { $pannaInfo['from'] = (int) $r0->lo; $pannaInfo['to'] = (int) $r0->hi; }
            }
        }
        return view('workers.form', ['w' => $w, 'pannaInfo' => $pannaInfo, 'assemblies' => $this->voters->assemblies(), 'booths' => $this->voters->booths($w->assembly_no ?: null),
            'usernames' => AppUser::orderBy('username')->pluck('username')->all(), 'mandals' => $mandals, 'linked' => $linked]);
    }

    public function save(Request $r, ?int $id = null)
    {
        // picked from the voter list by EPIC: the name always comes from the roll (no spelling mistakes); mobile and booth when left empty
        $epic = strtoupper(trim((string) $r->input('epic_no')));
        $voter = $epic !== '' ? $this->voterByEpic($epic) : null;
        if ($epic !== '' && !$voter) return back()->withInput()->with('error', t('worker.epicNotFound', $epic));
        if ($voter && Worker::where('voter_id', $voter->id)->where('id', '<>', $id ?? 0)->exists()) return back()->withInput()->with('error', t('worker.voterTaken', $voter->name));
        if ($voter) {
            $r->merge(['name' => $voter->name, 'mobile' => trim((string) $r->input('mobile')) ?: self::cleanMobile($voter->mobile),
                'booth_no' => $r->input('booth_no') ?: $voter->booth_no]);
            if (\App\Support\WorkerRoles::base($r->input('role')) !== 'LS_INCHARGE') $r->merge(['assembly_no' => $voter->assembly_no]);
        }
        // a panna pramukh is a voter of the booth they work in: picked from that booth's voter list, never typed in
        if (\App\Support\WorkerRoles::base($r->input('role')) === 'PANNA_PRAMUKH') {
            if (!$voter) return back()->withInput()->with('error', t('panna.mustBeVoter'));
            if ($r->filled('booth_no') && (int) $r->input('booth_no') !== (int) $voter->booth_no && $epic !== '' && !$id) {
                return back()->withInput()->with('error', t('panna.otherBooth', $voter->name, $voter->booth_no, $r->input('booth_no')));
            }
            $r->merge(['booth_no' => $voter->booth_no]);
        }
        $data = $r->validate([
            'name' => ['required', 'max:120'], 'mobile' => ['nullable', 'regex:/^[6-9][0-9]{9}$/'], 'assembly_no' => ['required', 'integer', 'min:1'],
            'booth_no' => ['nullable', 'integer', 'min:1'], 'role' => ['required', 'in:' . implode(',', \App\Support\WorkerRoles::codes(true, $id ? Worker::find($id)?->role : null))], 'username' => ['nullable', 'max:50'],
            'notes' => ['nullable', 'max:300'], 'mandal_id' => ['nullable', 'integer'], 'pages' => ['nullable', 'string', 'max:200'],
            'serial_from' => ['nullable', 'integer', 'min:1'], 'serial_to' => ['nullable', 'integer', 'min:1'],
        ], ['mobile.regex' => t('validation.mobile'), 'required' => t('validation.required')]);
        $data['assembly_no'] = $this->user()->restrict($data['assembly_no']);
        // organisation chain: a Lok Sabha in-charge covers every assembly; a mandal in-charge belongs to a mandal of the assembly
        if (\App\Support\WorkerRoles::base($data['role']) === 'LS_INCHARGE') {
            abort_if($this->user()->scoped(), 403);
            $data['assembly_no'] = Worker::ALL_ASSEMBLIES; $data['booth_no'] = null;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn('workers', 'mandal_id')) {
            $m = \App\Support\WorkerRoles::base($data['role']) === 'MANDAL_INCHARGE' && !empty($data['mandal_id']) ? \App\Models\Mandal::where('assembly_no', $data['assembly_no'])->find($data['mandal_id']) : null;
            if (\App\Support\WorkerRoles::base($data['role']) === 'MANDAL_INCHARGE' && !$m) return back()->withInput()->with('error', 'org.pickMandal');
            $data['mandal_id'] = $m?->id;
        } else unset($data['mandal_id']);
        // panna pramukh: roll pages (30 serials each) of their booth, or a serial range; never voters another panna pramukh already has
        $pages = null; $range = null;
        $isPanna = \App\Support\WorkerRoles::base($data['role']) === 'PANNA_PRAMUKH';
        if ($isPanna && trim((string) ($data['pages'] ?? '')) === '' && (!empty($data['serial_from']) || !empty($data['serial_to']))) {
            if (empty($data['booth_no'])) return back()->withInput()->with('error', t('panna.needBooth'));
            $from = (int) ($data['serial_from'] ?? 0) ?: 1; $to = (int) ($data['serial_to'] ?? 0) ?: $from;
            if ($to < $from) [$from, $to] = [$to, $from];
            $max = (int) Voter::where('assembly_no', $data['assembly_no'])->where('booth_no', $data['booth_no'])->max('serial_no');
            if (!$max || $from > $max) return back()->withInput()->with('error', t('panna.noSuchSerial', $max));
            $range = [$from, min($to, $max)];
        }
        unset($data['serial_from'], $data['serial_to']);
        if (\App\Support\Panna::available()) {
            if (\App\Support\WorkerRoles::base($data['role']) === 'PANNA_PRAMUKH' && trim((string) ($data['pages'] ?? '')) !== '') {
                if (empty($data['booth_no'])) return back()->withInput()->with('error', t('panna.needBooth'));
                $pages = \App\Support\Panna::parse($data['pages']);
                $max = \App\Support\Panna::count((int) $data['assembly_no'], (int) $data['booth_no']);
                $pages = array_values(array_filter($pages, fn ($p) => $p <= $max));
                if (!$pages) return back()->withInput()->with('error', t('panna.noSuchPage', $max));
                $clash = array_intersect_key(\App\Support\Panna::taken((int) $data['assembly_no'], (int) $data['booth_no'], $id), array_flip($pages));
                if ($clash) return back()->withInput()->with('error', t('panna.taken', \App\Support\Panna::format(array_keys($clash)), implode(', ', array_unique($clash))));
                $data['pages'] = \App\Support\Panna::format($pages);
            } else $data['pages'] = null;
        } else unset($data['pages']);
        $data['active'] = $r->boolean('active');
        foreach (['mobile', 'booth_no', 'username', 'notes'] as $k) $data[$k] = $data[$k] ?? null;
        if (\Illuminate\Support\Facades\Schema::hasColumn('workers', 'voter_id')) $data['voter_id'] = $voter?->id;
        if ($data['username'] && Worker::where('username', $data['username'])->where('id', '<>', $id ?? 0)->exists()) {
            return back()->withInput()->with('error', 'worker.userTaken');
        }
        $w = $id ? $this->find($id) : new Worker(['created_at' => now()]);
        $hadPages = $w->exists && \App\Support\Panna::available() && $w->pages;
        $w->fill($data)->save();
        if ($range) {
            $clash = \App\Support\Panna::assignRange($w, $range[0], $range[1]);
            if ($clash) return redirect('/workers/' . $w->id . '/edit')->withInput()->with('error', t('panna.rangeTaken', $range[0], $range[1], $clash));
        } elseif ($pages !== null) \App\Support\Panna::assign($w, $pages);
        elseif ($hadPages && !$w->pages) \App\Support\Panna::assign($w, []);   // pages cleared: voters released
        $this->audit()->log($id ? 'UPDATE' : 'CREATE', 'WORKER', $w->id, $w->name . ($w->pages ?? null ? ' (pages ' . $w->pages . ')' : ''));
        // added from a gap on the organisation page: go back there
        $back = (string) $r->input('return_to');
        if (preg_match('#^/organisation(/\d+)?$#', $back)) return redirect($back)->with('success', 'common.saved');
        return redirect('/workers/' . $w->id)->with('success', 'common.saved');
    }

    public function show(int $id)
    {
        $w = $this->find($id);
        $s = $this->stats([$w->id])[$w->id] ?? ['n' => 0, 'surveyed' => 0, 'mobile' => 0, 'support' => 0, 'voted' => 0];
        $ranges = Voter::where('worker_id', $w->id)->selectRaw('booth_no, min(serial_no) as lo, max(serial_no) as hi, count(*) as n')
            ->groupBy('booth_no')->orderBy('booth_no')->get();
        return view('workers.show', ['w' => $w, 's' => $s, 'ranges' => $ranges, 'booths' => $this->voters->booths($w->assembly_no)]);
    }

    /** Assign the voters of a booth with serial no. from..to to this worker. */
    public function assign(Request $r, int $id)
    {
        $w = $this->find($id);
        $d = $r->validate(['booth_no' => ['required', 'integer', 'min:1'], 'from' => ['required', 'integer', 'min:1'], 'to' => ['required', 'integer', 'min:1']]);
        [$lo, $hi] = [min($d['from'], $d['to']), max($d['from'], $d['to'])];
        $n = Voter::where('assembly_no', $w->assembly_no)->where('booth_no', $d['booth_no'])->whereBetween('serial_no', [$lo, $hi])
            ->when(!$r->boolean('replace'), fn ($q) => $q->whereNull('worker_id'))->update(['worker_id' => $w->id]);
        $this->audit()->log('UPDATE', 'WORKER', $w->id, "assigned $n voters: booth {$d['booth_no']} serial $lo-$hi");
        return redirect('/workers/' . $w->id)->with('success', t('worker.assigned', $n));
    }

    public function unassign(int $id)
    {
        $w = $this->find($id);
        $n = Voter::where('worker_id', $w->id)->update(['worker_id' => null]);
        $this->audit()->log('UPDATE', 'WORKER', $w->id, "unassigned $n voters");
        return redirect('/workers/' . $w->id)->with('success', t('worker.unassigned', $n));
    }

    /**
     * Panna split: the booth's roll in serial order is divided among its panna pramukhs in equal consecutive
     * pieces, never splitting a house. Voters already assigned keep their worker unless "replace" is ticked.
     */
    public function panna(Request $r)
    {
        $a = $this->user()->restrict($r->input('assemblyNo'));
        $b = (int) $r->input('boothNo');
        $workers = Worker::where('assembly_no', $a)->where('booth_no', $b)->whereIn('role', \App\Support\WorkerRoles::like('PANNA_PRAMUKH'))->where('active', true)->orderBy('id')->get();
        $back = '/workers?' . http_build_query(['assemblyNo' => $a, 'boothNo' => $b]);
        if (!$a || !$b || $workers->isEmpty()) return redirect($back)->with('error', 'worker.noPanna');
        // by pages (30 serials each): the free pages, in order, go in equal consecutive blocks to the panna pramukhs
        // without pages ("replace": all pages to all of them)
        if (\App\Support\Panna::available()) {
            $n = \App\Support\Panna::count($a, $b);
            $replace = $r->boolean('replace');
            $targets = $replace ? $workers : $workers->filter(fn ($w) => !$w->pages)->values();
            $free = $replace ? range(1, max(1, $n)) : array_values(array_diff(range(1, max(1, $n)), array_keys(\App\Support\Panna::taken($a, $b))));
            if (!$n || !$free || $targets->isEmpty()) return redirect($back)->with('error', 'worker.nothingToSplit');
            $per = (int) ceil(count($free) / $targets->count()); $assigned = 0;
            foreach ($targets as $k => $w) {
                $mine = array_slice($free, $k * $per, $per);
                $w->update(['pages' => $mine ? \App\Support\Panna::format($mine) : null]);
                $assigned += \App\Support\Panna::assign($w, $mine);
            }
            $this->audit()->log('UPDATE', 'WORKER', null, "panna split booth $b: " . count($free) . " pages among {$targets->count()} panna pramukhs");
            return redirect($back)->with('success', t('panna.splitDone', count($free), $targets->count(), $assigned));
        }
        $vs = Voter::where('assembly_no', $a)->where('booth_no', $b)->when(!$r->boolean('replace'), fn ($q) => $q->whereNull('worker_id'))
            ->where(fn ($q) => $q->where('deleted', false)->orWhereNull('deleted'))->orderByRaw('serial_no is null')->orderBy('serial_no')->get(['id', 'house_no', 'address']);
        if ($vs->isEmpty()) return redirect($back)->with('error', 'worker.nothingToSplit');
        $houses = [];
        foreach ($vs as $v) $houses[Text::houseKey($v->house_no) === '' ? '#' . $v->id : Text::houseKey($v->house_no) . '|' . mb_strtolower(trim((string) $v->address))][] = $v->id;
        $per = (int) ceil($vs->count() / $workers->count());
        $i = 0; $count = 0; $done = [];
        foreach ($houses as $ids) {
            if ($count >= $per && $i < $workers->count() - 1) { $i++; $count = 0; }
            $done[$workers[$i]->id] = array_merge($done[$workers[$i]->id] ?? [], $ids); $count += count($ids);
        }
        foreach ($done as $wid => $ids) foreach (array_chunk($ids, 500) as $chunk) Voter::whereIn('id', $chunk)->update(['worker_id' => $wid]);
        $this->audit()->log('UPDATE', 'WORKER', null, "panna split booth $b: {$vs->count()} voters among {$workers->count()} panna pramukhs");
        return redirect($back)->with('success', t('worker.split', $vs->count(), $workers->count()));
    }

    public function destroy(int $id)
    {
        $w = $this->find($id);
        Voter::where('worker_id', $w->id)->update(['worker_id' => null]);
        \App\Models\Grievance::where('worker_id', $w->id)->update(['worker_id' => null]);
        $w->delete();
        $this->audit()->log('DELETE', 'WORKER', $id, $w->name);
        return redirect('/workers?assemblyNo=' . $w->assembly_no)->with('success', 'common.deleted');
    }
}
