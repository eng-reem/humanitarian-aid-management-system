<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('Notifications/Index', [
            'notifications' => $request->user()->notifications()->paginate(25)->through(fn ($n) => self::row($n)),
        ]);
    }

    /** Opens the linked page and marks the alert as read. */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->data['url'] ?? '/notifications');
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back();
    }

    public static function row($n): array
    {
        return ['id' => $n->id, 'type' => $n->data['type'] ?? '', 'params' => $n->data['params'] ?? [], 'read' => $n->read_at !== null, 'at' => $n->created_at?->toIso8601String()];
    }
}
