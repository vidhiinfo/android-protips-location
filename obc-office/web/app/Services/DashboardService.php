<?php

namespace App\Services;

use App\Models\Biodata;
use App\Models\Designation;
use App\Models\District;
use App\Models\Member;
use App\Models\MpladsCommunication;
use App\Models\MpladsWork;
use App\Models\ParliamentQuestion;
use App\Models\Petition;
use App\Models\RailwayEqRequest;
use App\Models\ScheduleItem;
use App\Models\State;
use App\Models\Task;
use App\Models\TransferCommunication;
use App\Models\TransferRequest;
use App\Models\User;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Builds dashboard numbers; shared by the web dashboard and the mobile API. */
class DashboardService
{
    public function __construct(private User $user) {}

    private function members()
    {
        return $this->user->applyGeoScope(Member::query())->where('status', '!=', 'removed');
    }

    public function totals(): array
    {
        $m = $this->members();

        return [
            'bearers' => (clone $m)->where('type', 'bearer')->where('status', 'active')->count(),
            'workers' => (clone $m)->where('type', 'worker')->where('status', 'active')->count(),
            'proposed' => (clone $m)->where('status', 'proposed')->count(),
            'missing_photo' => (clone $m)->whereNull('photo_path')->count(),
            'missing_mobile' => (clone $m)->whereNull('mobile')->count(),
            'added_this_month' => (clone $m)->where('created_at', '>=', now()->startOfMonth())->count(),
        ];
    }

    /** Per-state (or per-district for state admins) breakdown. */
    public function breakdown(): array
    {
        $byDistrict = $this->user->role !== 'super_admin' && $this->user->role !== 'national_staff';
        $group = $byDistrict ? 'district_id' : 'state_id';

        $rows = $this->members()
            ->select($group.' as gid',
                DB::raw("SUM(CASE WHEN type='bearer' AND status='active' THEN 1 ELSE 0 END) as bearers"),
                DB::raw("SUM(CASE WHEN type='worker' AND status='active' THEN 1 ELSE 0 END) as workers"),
                DB::raw('SUM(CASE WHEN photo_path IS NULL THEN 1 ELSE 0 END) as no_photo'),
                DB::raw('MAX(updated_at) as last_update'))
            ->groupBy($group)->get()->keyBy('gid');

        $areas = $byDistrict
            ? District::when($this->user->role === 'state_admin', fn ($q) => $q->where('state_id', $this->user->state_id))
                ->when($this->user->role === 'district_admin', fn ($q) => $q->where('id', $this->user->district_id))
                ->orderBy('name')->get(['id', 'name'])
            : State::orderBy('name')->get(['id', 'name']);

        // Sanctioned seats at the level directly managed (state level for national view, district for state view).
        $level = $byDistrict ? 'district' : 'state';
        $sanctioned = (int) Designation::where('level', $level)->sum('max_count');
        $filled = $this->members()->where('type', 'bearer')->where('status', 'active')->where('level', $level)
            ->select($group.' as gid', DB::raw('COUNT(*) as c'))->groupBy($group)->pluck('c', 'gid');

        return [
            'by' => $byDistrict ? 'District' : 'State',
            'rows' => $areas->map(function ($a) use ($rows, $sanctioned, $filled) {
                $r = $rows->get($a->id);
                $f = (int) ($filled[$a->id] ?? 0);

                return [
                    'id' => $a->id, 'name' => $a->name,
                    'bearers' => (int) ($r->bearers ?? 0), 'workers' => (int) ($r->workers ?? 0),
                    'no_photo' => (int) ($r->no_photo ?? 0), 'last_update' => $r->last_update ?? null,
                    'posts_filled' => $f, 'posts_sanctioned' => $sanctioned,
                    'vacancies' => max(0, $sanctioned - $f),
                ];
            })->values()->all(),
        ];
    }

    public function officeToday(): array
    {
        if (! $this->user->canView('schedule') && ! $this->user->canView('petitions') && ! $this->user->canView('biodata') && ! $this->user->canView('mplads')) {
            return [];
        }
        $closed = setting('petition_closed_status', 'closed');

        return [
            'schedule' => $this->user->canView('schedule')
                ? ScheduleItem::whereDate('start_at', today())->orderBy('start_at')->get() : collect(),
            'visitors_today' => $this->user->canView('visitors') ? Visitor::whereDate('visited_at', today())->count() : null,
            'petitions_open' => $this->user->canView('petitions') ? Petition::where('status', '!=', $closed)->count() : null,
            'mplads_overdue' => $this->user->canView('mplads') && Schema::hasTable('mplads_communications')
                ? MpladsCommunication::where('direction', 'outgoing')->whereNull('replied_at')->whereDate('reply_due_on', '<', today())
                    ->whereIn('work_id', $this->user->applyGeoScope(MpladsWork::query())->select('id'))->count() : null,
            'biodata_month' => $this->user->canView('biodata')
                ? $this->user->applyGeoScope(Biodata::query())->where('received_on', '>=', now()->startOfMonth())->count() : null,
            'petitions_overdue' => $this->user->canView('petitions')
                ? Petition::where('status', '!=', $closed)->whereDate('due_date', '<', today())->count() : null,
        ];
    }

    public function myTasks()
    {
        return Task::where('assigned_to', $this->user->id)->where('status', '!=', 'done')->orderBy('due_date')->limit(8)->get();
    }

    /** Geo scope for tables whose district column is not called district_id. */
    private function geo(Builder $q, string $state = 'state_id', string $district = 'district_id'): Builder
    {
        return match ($this->user->role) {
            'state_admin' => $q->where($state, $this->user->state_id),
            'district_admin' => $q->where($district, $this->user->district_id),
            default => $q,
        };
    }

    private function transfers(): Builder
    {
        return $this->geo(TransferRequest::query(), 'current_state_id', 'current_district_id');
    }

    /** "Needs attention today": only items the user may open, most urgent first. */
    public function attention(): array
    {
        $u = $this->user;
        $closed = setting('petition_closed_status', 'closed');
        $items = [];
        $add = function (string $module, string $label, int $count, string $href, string $hint, string $tone = 'red') use ($u, &$items) {
            if ($u->canView($module)) {
                $items[] = compact('module', 'label', 'count', 'href', 'hint', 'tone');
            }
        };

        if (Schema::hasTable('railway_eq_requests')) {
            $add('railway_eq', 'Railway EQ — journey soon, no letter', RailwayEqRequest::where('status', 'requested')
                ->whereBetween('journey_date', [today(), today()->addDays(2)])->count(),
                route('railway-eq.index', ['status' => 'requested', 'when' => 'upcoming']), 'Journey within 48 hours');
        }
        $add('tasks', 'My tasks overdue or due today', Task::where('assigned_to', $u->id)->where('status', '!=', 'done')
            ->whereDate('due_date', '<=', today())->count(), route('tasks.index', ['assigned_to' => $u->id]), 'Assigned to you', 'amber');
        if (Schema::hasTable('transfer_communications')) {
            $add('transfers', 'Transfer replies overdue', TransferCommunication::where('direction', 'outgoing')->whereNull('replied_at')
                ->whereDate('reply_due_on', '<', today())->whereIn('transfer_id', $this->transfers()->select('id'))->count(),
                route('transfers.index', ['overdue' => 1]), 'Department has not replied');
        }
        if (Schema::hasTable('mplads_communications')) {
            $add('mplads', 'MPLADS replies overdue', MpladsCommunication::where('direction', 'outgoing')->whereNull('replied_at')
                ->whereDate('reply_due_on', '<', today())->whereIn('work_id', $u->applyGeoScope(MpladsWork::query())->select('id'))->count(),
                route('mplads.index', ['overdue' => 1, 'financial_year' => '']), 'Department has not replied');
        }
        $add('petitions', 'Petitions past due date', $u->applyGeoScope(Petition::query())->where('status', '!=', $closed)
            ->whereDate('due_date', '<', today())->count(), route('petitions.index', ['overdue' => 1]), 'Still open');
        $add('members', 'Bearers pending approval', $this->members()->where('status', 'proposed')->count(),
            route('members.index', ['status' => 'proposed']), 'Proposed, not yet approved', 'amber');

        usort($items, fn ($a, $b) => [$b['count'] > 0, $a['tone'] === 'red'] <=> [$a['count'] > 0, $b['tone'] === 'red']);

        return $items;
    }

    /** One summary card per President's Office module the user can see. */
    public function presidentOffice(): array
    {
        $u = $this->user;
        $cards = [];
        $month = now()->startOfMonth();

        if ($u->canView('parliament') && Schema::hasTable('parliament_questions')) {
            $session = ParliamentQuestion::whereNotNull('session_name')->latest('raised_on')->latest('id')->value('session_name');
            $q = ParliamentQuestion::when($session, fn ($x) => $x->where('session_name', $session));
            $cards['parliament'] = [
                'title' => 'Parliament', 'icon' => '🎙️', 'href' => route('parliament.index', array_filter(['session_name' => $session])),
                'subtitle' => $session ? lookup_label('parl_session', $session) : 'All questions',
                'stats' => [
                    ['Questions', (clone $q)->count()],
                    ['Raised', (clone $q)->whereIn('status', ['raised', 'answered'])->count()],
                    ['Answered', (clone $q)->where('status', 'answered')->count()],
                    ['Awaiting answer', (clone $q)->whereIn('status', ['submitted', 'admitted', 'raised'])->count(), 'amber'],
                ],
            ];
        }
        if ($u->canView('railway_eq') && Schema::hasTable('railway_eq_requests')) {
            $q = RailwayEqRequest::where('received_on', '>=', $month);
            $cards['railway_eq'] = [
                'title' => 'Railway EQ', 'icon' => '🚆', 'href' => route('railway-eq.index', ['when' => 'all']), 'subtitle' => 'This month',
                'stats' => [
                    ['Requests', (clone $q)->count()],
                    ['Letters sent', (clone $q)->whereIn('status', ['letter_sent', 'confirmed', 'not_confirmed'])->count()],
                    ['Confirmed', (clone $q)->where('status', 'confirmed')->count(), 'green'],
                    ['Not confirmed', (clone $q)->where('status', 'not_confirmed')->count(), 'amber'],
                ],
            ];
        }
        if ($u->canView('transfers') && Schema::hasTable('transfer_requests')) {
            $open = ['received', 'recommended', 'under_consideration'];
            $cards['transfers'] = [
                'title' => 'Transfers', 'icon' => '🔁', 'href' => route('transfers.index'), 'subtitle' => 'Open requests and this year',
                'stats' => [
                    ['Open', $this->transfers()->whereIn('status', $open)->count()],
                    ['Reply awaited', $this->transfers()->whereIn('status', $open)->whereHas('communications', fn ($c) => $c->where('direction', 'outgoing')->whereNull('replied_at'))->count(), 'amber'],
                    ['Transferred (year)', $this->transfers()->where('status', 'transferred')->whereYear('updated_at', now()->year)->count(), 'green'],
                    ['Received (month)', $this->transfers()->where('received_on', '>=', $month)->count()],
                ],
            ];
        }
        if ($u->canView('petitions')) {
            $closed = setting('petition_closed_status', 'closed');
            $p = fn () => $u->applyGeoScope(Petition::query());
            $cards['petitions'] = [
                'title' => 'Petitions', 'icon' => '📨', 'href' => route('petitions.index'), 'subtitle' => 'This month',
                'stats' => [
                    ['Received', $p()->where('received_on', '>=', $month)->count()],
                    ['Resolved', $p()->where('status', $closed)->where('updated_at', '>=', $month)->count(), 'green'],
                    ['Open', $p()->where('status', '!=', $closed)->count()],
                    ['Overdue', $p()->where('status', '!=', $closed)->whereDate('due_date', '<', today())->count(), 'red'],
                ],
            ];
        }

        if ($u->canView('mplads') && Schema::hasTable('mplads_works')) {
            $fy = MpladsWork::fyFor();
            $q = $u->applyGeoScope(MpladsWork::query())->where('financial_year', $fy)->where('status', '!=', 'rejected');
            $ent = (float) setting('mplads_annual_entitlement', 50000000);
            $rec = (float) (clone $q)->where('status', '!=', 'proposed')->sum(DB::raw('COALESCE(sanctioned_amount, estimated_cost, 0)'));
            $cards['mplads'] = [
                'title' => 'MPLADS', 'icon' => '🏗️', 'href' => route('mplads.index'), 'subtitle' => 'Financial year '.$fy,
                'money' => [
                    'entitlement' => $ent, 'recommended' => $rec,
                    'sanctioned' => (float) (clone $q)->sum('sanctioned_amount'), 'released' => (float) (clone $q)->sum('released_amount'),
                ],
                'stats' => [
                    ['Works', (clone $q)->count()],
                    ['On hold', (clone $q)->where('status', 'on_hold')->count(), 'amber'],
                    ['Completed', (clone $q)->where('status', 'completed')->count(), 'green'],
                ],
            ];
        }

        return $cards;
    }

    /** Organisation health: strongest / weakest areas, data quality, and per-state map data. */
    public function health(array $breakdown): array
    {
        $rows = collect($breakdown['rows']);
        $m = $this->members()->where('status', 'active');
        $total = (clone $m)->count();
        $pct = fn (int $n) => $total ? (int) round($n / $total * 100) : 0;
        $stale = now()->subDays(30);

        return [
            'top' => $rows->sortByDesc('bearers')->filter(fn ($r) => $r['bearers'] > 0)->take(5)->values()->all(),
            'weak' => $rows->sortBy(fn ($r) => [$r['bearers'], $r['name']])->take(5)->values()->all(),
            'active_total' => $total,
            'quality' => [
                ['Photo', $pct((clone $m)->whereNotNull('photo_path')->count()), 'photo'],
                ['Mobile', $pct((clone $m)->whereNotNull('mobile')->count()), 'mobile'],
                ['Date of birth', $pct((clone $m)->whereNotNull('dob')->count()), 'dob'],
            ],
            'stale' => $rows->filter(fn ($r) => ! $r['last_update'] || $r['last_update'] < $stale)->count(),
            'areas_total' => $rows->count(),
            'max' => max(1, (int) $rows->max('bearers')),
            'by_id' => $rows->keyBy('id')->all(),
            'stale_before' => $stale,
        ];
    }
}
