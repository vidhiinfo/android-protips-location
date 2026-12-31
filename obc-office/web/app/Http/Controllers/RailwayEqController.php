<?php

namespace App\Http\Controllers;

use App\Mail\LetterMail;
use App\Models\AuditLog;
use App\Models\Lookup;
use App\Models\RailwayEqRequest;
use App\Services\Integrations;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Railway Emergency Quota (EQ) requests: register + automatic request letter on the MP's letterhead. */
class RailwayEqController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('module:railway_eq'),
            new Middleware('module:railway_eq,manage', except: ['index', 'show', 'letter', 'pnr']),
        ];
    }

    public function index(Request $request)
    {
        $q = RailwayEqRequest::query();
        if ($term = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('pnr', 'like', "%$term%")->orWhere('train_no', 'like', "%$term%")->orWhere('train_name', 'like', "%$term%")
                ->orWhere('requested_by', 'like', "%$term%")->orWhere('passengers', 'like', "%$term%")->orWhere('reference_no', 'like', "%$term%"));
        }
        if ($request->filled('status')) {
            $q->where('status', $request->query('status'));
        }
        match ($request->query('when', 'upcoming')) {
            'upcoming' => $q->whereDate('journey_date', '>=', today()),
            'past' => $q->whereDate('journey_date', '<', today()),
            default => null,
        };
        $rows = $q->orderBy('journey_date', $request->query('when', 'upcoming') === 'past' ? 'desc' : 'asc')->orderByDesc('id')
            ->paginate((int) setting('per_page', 25))->withQueryString();

        return view('railway-eq.index', $this->formData() + ['rows' => $rows,
            'todayCount' => RailwayEqRequest::whereDate('journey_date', today())->count(),
            'tomorrowCount' => RailwayEqRequest::whereDate('journey_date', today()->addDay())->count()]);
    }

    public function create()
    {
        return view('railway-eq.form', $this->formData() + ['eq' => new RailwayEqRequest([
            'received_on' => today(), 'journey_date' => today()->addDay(), 'status' => 'requested', 'addressee' => 'crs',
            'passengers' => [['name' => '', 'age' => '', 'gender' => '', 'status' => '']],
        ])]);
    }

    public function store(Request $request)
    {
        $eq = new RailwayEqRequest($this->validated($request));
        $eq->created_by = $request->user()->id;
        $eq->save();
        AuditLog::record('create', $eq, $eq->reference_no.' PNR '.$eq->pnr);

        return $request->input('after') === 'print'
            ? redirect()->route('railway-eq.letter', $eq)
            : redirect()->route('railway-eq.show', $eq)->with('ok', "Saved as {$eq->reference_no}.");
    }

    public function show(RailwayEqRequest $railway_eq)
    {
        return view('railway-eq.show', $this->formData() + ['eq' => $railway_eq]);
    }

    public function edit(RailwayEqRequest $railway_eq)
    {
        return view('railway-eq.form', $this->formData() + ['eq' => $railway_eq]);
    }

    public function update(Request $request, RailwayEqRequest $railway_eq)
    {
        $railway_eq->update($this->validated($request));
        AuditLog::record('update', $railway_eq, $railway_eq->reference_no);

        return $request->input('after') === 'print'
            ? redirect()->route('railway-eq.letter', $railway_eq)
            : redirect()->route('railway-eq.show', $railway_eq)->with('ok', 'Saved.');
    }

    public function destroy(RailwayEqRequest $railway_eq)
    {
        AuditLog::record('delete', $railway_eq, $railway_eq->reference_no);
        $railway_eq->delete();

        return redirect()->route('railway-eq.index')->with('ok', 'Removed.');
    }

    public function updateStatus(Request $request, RailwayEqRequest $railway_eq)
    {
        $railway_eq->update($request->validate(['status' => ['required', Rule::in(array_keys(Lookup::options('eq_status', true)))]]));

        return back()->with('ok', 'Status updated.');
    }

    /** The automatic EQ request letter (printing it marks the request "Letter sent"). */
    public function letter(Request $request, RailwayEqRequest $railway_eq)
    {
        if ($railway_eq->status === 'requested' && $request->user()->canManage('railway_eq')) {
            $railway_eq->update(['status' => 'letter_sent']);
        }

        return view('letters.print', $this->letterData($railway_eq));
    }

    /** Email the same letter to the railway office (SMTP from Settings → Integrations). */
    public function email(Request $request, RailwayEqRequest $railway_eq)
    {
        $data = $request->validate(['to' => 'required|string|max:500', 'cc_requester' => 'nullable|string|max:150']);
        $to = collect(preg_split('/[\s,;]+/', $data['to']))->filter()->values();
        $cc = collect(preg_split('/[\s,;]+/', (string) ($data['cc_requester'] ?? '')))->filter()->values();
        foreach ($to->merge($cc) as $addr) {
            if (! filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                return back()->withErrors(['to' => "Not a valid email address: $addr"])->withInput();
            }
        }
        if (! Integrations::mailConfigured()) {
            return back()->withErrors(['to' => 'Email is not set up yet. Super admin: Settings → Integrations → Email.']);
        }
        $letter = $this->letterData($railway_eq);
        try {
            Mail::to($to->all())->cc($cc->all())->send(new LetterMail($letter));
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['to' => 'Email could not be sent: '.Str::limit($e->getMessage(), 180)]);
        }
        $railway_eq->forceFill(['emailed_at' => now(), 'emailed_to' => $to->implode(', '), 'addressee_email' => $railway_eq->addressee_email ?: $to->first(),
            'status' => $railway_eq->status === 'requested' ? 'letter_sent' : $railway_eq->status])->save();
        AuditLog::record('email', $railway_eq, 'EQ letter to '.$to->implode(', '));

        return back()->with('ok', 'Letter emailed to '.$to->implode(', ').'.');
    }

    /** JSON: details for a PNR from the configured provider (used by the form's "Fetch" button). */
    public function pnr(Request $request, string $pnr)
    {
        abort_unless(preg_match('/^\d{10}$/', $pnr), 422, 'PNR must be 10 digits.');
        if (! Integrations::pnrConfigured()) {
            return response()->json(['message' => 'PNR lookup is not set up. Super admin: Settings → Integrations → PNR status.'], 422);
        }
        try {
            return response()->json(Integrations::lookupPnr($pnr));
        } catch (\Throwable $e) {
            return response()->json(['message' => Str::limit($e->getMessage(), 200)], 502);
        }
    }

    /** Refresh the RAC / WL status of a saved request from the PNR service. */
    public function refreshPnr(RailwayEqRequest $railway_eq)
    {
        if (! Integrations::pnrConfigured()) {
            return back()->withErrors(['pnr' => 'PNR lookup is not set up (Settings → Integrations).']);
        }
        try {
            $d = Integrations::lookupPnr($railway_eq->pnr);
        } catch (\Throwable $e) {
            return back()->withErrors(['pnr' => Str::limit($e->getMessage(), 200)]);
        }
        $pax = collect($railway_eq->passengers ?? [])->values()->map(function ($p, $i) use ($d) {
            $p['status'] = $d['passengers'][$i]['status'] ?? ($p['status'] ?? '');

            return $p;
        })->all();
        $allConfirmed = $pax && collect($pax)->every(fn ($p) => preg_match('/^(CNF|[A-Z]{1,2}\d+\s*\/?\s*\d+)/i', trim((string) $p['status'])) && ! preg_match('/RAC|WL/i', (string) $p['status']));
        $railway_eq->forceFill(['passengers' => $pax, 'current_status' => $d['current_status'] ?: $railway_eq->current_status, 'pnr_checked_at' => now()]
            + ($allConfirmed && in_array($railway_eq->status, ['requested', 'letter_sent'], true) ? ['status' => 'confirmed'] : []))->save();

        return back()->with('ok', 'PNR status: '.($d['current_status'] ?: 'no status returned').($allConfirmed ? ' — marked Confirmed.' : ''));
    }

    private function letterData(RailwayEqRequest $eq): array
    {
        $rows = collect($eq->passengers ?? [])->filter(fn ($p) => filled($p['name'] ?? null))->values();
        $table = '<table style="border-collapse:collapse;width:100%"><tr><th>पीएनआर / PNR</th><td colspan="3"><b>'.e($eq->pnr).'</b></td></tr>'
            .'<tr><th>गाड़ी / Train</th><td colspan="3">'.e(trim($eq->train_no.' '.$eq->train_name)).'</td></tr>'
            .'<tr><th>यात्रा तिथि / Date</th><td>'.e($eq->journey_date->format('d.m.Y')).'</td><th>श्रेणी / Class</th><td>'.e(lookup_label('rail_class', $eq->travel_class) ?: '—').'</td></tr>'
            .'<tr><th>कहाँ से / From</th><td>'.e($eq->from_station ?: '—').'</td><th>कहाँ तक / To</th><td>'.e($eq->to_station ?: '—').'</td></tr>'
            .($eq->boarding_station ? '<tr><th>बोर्डिंग / Boarding</th><td colspan="3">'.e($eq->boarding_station).'</td></tr>' : '')
            .'</table><table style="border-collapse:collapse;width:100%;margin-top:10px"><tr><th>#</th><th>यात्री का नाम / Passenger</th><th>आयु</th><th>लिंग</th><th>वर्तमान स्थिति / Status</th></tr>';
        foreach ($rows as $i => $p) {
            $table .= '<tr><td>'.($i + 1).'</td><td>'.e($p['name']).'</td><td>'.e($p['age'] ?? '').'</td><td>'.e($p['gender'] ?? '').'</td><td>'.e(($p['status'] ?? '') ?: ($eq->current_status ?? '')).'</td></tr>';
        }
        $table .= '</table>';

        return [
            'letterNo' => $eq->letter_no, 'date' => now(), 'department' => null,
            'toLines' => array_filter([lookup_label('rail_addressee', $eq->addressee), $eq->addressee_place]),
            'subject' => 'आपातकालीन कोटा (EQ) के अंतर्गत आरक्षण की पुष्टि हेतु — PNR '.$eq->pnr,
            'refLine' => 'संदर्भ: '.$eq->reference_no.($eq->requested_by ? ' · अनुरोधकर्ता: '.$eq->requested_by : ''),
            'body' => strtr((string) setting('railway_eq_template'), ['{reason}' => $eq->reason ?: '—', '{pnr}' => $eq->pnr, '{train}' => trim($eq->train_no.' '.$eq->train_name)]),
            'extraHtml' => $table, 'backUrl' => route('railway-eq.show', $eq), 'backLabel' => $eq->reference_no,
        ];
    }

    private function validated(Request $request): array
    {
        $in = fn (string $g) => Rule::in(array_keys(Lookup::options($g, true)));
        $data = $request->validate([
            'received_on' => 'required|date',
            'requested_by' => 'nullable|string|max:150',
            'requester_mobile' => 'nullable|string|max:15',
            'pnr' => ['required', 'regex:/^\d{10}$/'],
            'train_no' => 'nullable|string|max:10',
            'train_name' => 'nullable|string|max:150',
            'journey_date' => 'required|date',
            'from_station' => 'nullable|string|max:100',
            'to_station' => 'nullable|string|max:100',
            'boarding_station' => 'nullable|string|max:100',
            'travel_class' => ['nullable', $in('rail_class')],
            'current_status' => 'nullable|string|max:100',
            'passengers' => 'nullable|array|max:6',
            'passengers.*.name' => 'nullable|string|max:100',
            'passengers.*.age' => 'nullable|integer|min:0|max:120',
            'passengers.*.gender' => 'nullable|in:M,F,T',
            'passengers.*.status' => 'nullable|string|max:40',
            'reason' => 'nullable|string|max:255',
            'addressee' => ['nullable', $in('rail_addressee')],
            'addressee_place' => 'nullable|string|max:150',
            'addressee_email' => 'nullable|email|max:150',
            'letter_no' => 'nullable|string|max:60',
            'status' => ['required', $in('eq_status')],
            'notes' => 'nullable|string|max:2000',
        ], ['pnr.regex' => 'PNR must be exactly 10 digits.']);
        $data['passengers'] = collect($data['passengers'] ?? [])->filter(fn ($p) => filled($p['name'] ?? null))->values()->all();
        if (! $data['passengers']) {
            throw ValidationException::withMessages(['passengers' => 'Add at least one passenger.']);
        }

        return $data;
    }

    private function formData(): array
    {
        return ['statuses' => Lookup::options('eq_status'), 'classes' => Lookup::options('rail_class'), 'addressees' => Lookup::options('rail_addressee')];
    }
}
