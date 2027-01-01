<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class AuditController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('module:audit')];
    }

    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->query('action')))
            ->when($request->filled('entity'), fn ($q) => $q->where('entity', $request->query('entity')))
            ->when($request->filled('user_id'), fn ($q) => $q->where('user_id', $request->query('user_id')))
            ->latest('id')->paginate(50)->withQueryString();

        return view('audit.index', [
            'logs' => $logs,
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'entities' => AuditLog::whereNotNull('entity')->distinct()->orderBy('entity')->pluck('entity'),
            'total' => AuditLog::count(),
        ]);
    }

    /** Super admin only: delete all entries, or those older than N days. The clearing itself is logged. */
    public function clear(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'older_than' => 'required|in:all,30,90,180,365',
            'confirm' => ['required', 'string', function ($attr, $value, $fail) {
                if (mb_strtoupper(trim((string) $value)) !== 'CLEAR') {
                    $fail('Type CLEAR to confirm.');
                }
            }],
        ]);

        $q = AuditLog::query();
        if ($data['older_than'] !== 'all') {
            $q->where('created_at', '<', now()->subDays((int) $data['older_than']));
        }
        $deleted = $q->delete();

        $what = $data['older_than'] === 'all' ? 'all entries' : 'entries older than '.$data['older_than'].' days';
        AuditLog::record('clear', null, "Audit log cleared: {$what} ({$deleted} removed)");

        return redirect()->route('audit.index')->with('ok', "Audit log cleared: {$deleted} ".($deleted === 1 ? 'entry' : 'entries').' removed.');
    }
}
