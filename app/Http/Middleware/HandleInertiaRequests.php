<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Data every Vue page receives as props: the user, their permissions
     * (to show or hide buttons — the server still enforces them), the
     * current language and its translations, and flash messages.
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $locale = app()->getLocale();
        $file = lang_path($locale.'.json');

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'office' => $user->office?->name,
                    'roles' => $user->getRoleNames(),
                    'avatar' => null,
                ] : null,
                'permissions' => $user ? $user->getAllPermissions()->pluck('name') : [],
            ],
            // Unread alerts for the bell (5 latest), loaded on every page.
            'alerts' => fn () => $user ? [
                'unread' => $user->unreadNotifications()->count(),
                'latest' => $user->notifications()->limit(5)->get()->map(fn ($n) => \App\Modules\Core\Http\Controllers\NotificationController::row($n)),
            ] : null,
            'locale' => $locale,
            'dir' => $locale === 'ar' ? 'rtl' : 'ltr',
            'translations' => fn () => file_exists($file) ? json_decode(file_get_contents($file), true) : [],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ]);
    }
}
