<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Models\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('core.audit.view'), 403);

        $logs = AuditLog::with('user')
            ->when($request->input('action'), fn ($q, $v) => $q->where('action', 'like', "{$v}%"))
            ->when($request->input('channel'), fn ($q, $v) => $q->where('channel', $v))
            ->latest('id')->paginate(30)->withQueryString()
            ->through(fn ($l) => [
                'id' => $l->id, 'action' => $l->action, 'user' => $l->user?->name, 'channel' => $l->channel,
                'subject' => $l->subject_type ? "{$l->subject_type} #{$l->subject_id}" : null,
                'properties' => $l->properties, 'created_at' => $l->created_at->toIso8601String(),
            ]);

        return Inertia::render('Audit/Index', ['logs' => $logs, 'filters' => $request->only(['action', 'channel'])]);
    }

    public function locale(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, ['ar', 'en'], true), 404);
        $request->user()?->update(['locale' => $locale]);
        session(['locale' => $locale]);

        return back();
    }
}
