<?php

// OpenRiC Workspace - the error log for the installation's operators (openric/workspace#21), as Heratio's
// /admin/errorLog: open, resolved or all, searched; one resolved, reopened or deleted; all read, all resolved, or
// those not seen for a number of days cleared.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Operations\Health;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ErrorLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless(Health::operator($request->user()), 403);
        $status = in_array($request->query('status'), ['open', 'resolved', 'all'], true) ? $request->query('status') : 'open';
        $search = trim((string) $request->query('search'));
        $errors = DB::table('error_log')
            ->when($status === 'open', fn ($q) => $q->whereNull('resolved_at'))
            ->when($status === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->whereLike('message', "%$search%")->orWhereLike('exception_class', "%$search%")
                ->orWhereLike('origin', "%$search%")->orWhereLike('file', "%$search%")))
            ->orderByDesc('last_seen_at')->paginate(25)->withQueryString();

        return view('operations.errors', ['errors' => $errors, 'status' => $status, 'search' => $search,
            'unread' => DB::table('error_log')->where('is_read', false)->count(), 'retention' => (int) config('workspace.error_log_retention_days')]);
    }

    public function act(Request $request, string $error, string $action): RedirectResponse
    {
        abort_unless(Health::operator($request->user()), 403);
        $row = DB::table('error_log')->where('id', $error);
        abort_unless($row->exists(), 404);
        match ($action) {
            'resolve' => $row->update(['resolved_at' => now(), 'resolved_by_id' => $request->user()->id, 'is_read' => true]),
            'reopen' => $row->update(['resolved_at' => null, 'resolved_by_id' => null]),
            'delete' => $row->delete(),
        };

        return back()->with('status', match ($action) {
            'resolve' => __('The error is resolved.'), 'reopen' => __('The error is open again.'), 'delete' => __('The error was deleted.'),
        });
    }

    public function all(Request $request, string $action): RedirectResponse
    {
        abort_unless(Health::operator($request->user()), 403);
        $days = max(1, (int) $request->input('days', 30));
        $count = match ($action) {
            'read' => DB::table('error_log')->where('is_read', false)->update(['is_read' => true]),
            'resolve' => DB::table('error_log')->whereNull('resolved_at')->update(['resolved_at' => now(), 'resolved_by_id' => $request->user()->id, 'is_read' => true]),
            'clear' => DB::table('error_log')->where('last_seen_at', '<', now()->subDays($days))->delete(),
        };

        return redirect()->route('operations.errors')->with('status', trans_choice(':count error changed.|:count errors changed.', $count, ['count' => $count]));
    }
}
