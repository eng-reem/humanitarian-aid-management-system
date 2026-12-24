<?php

namespace App\Modules\Core\Support;

use App\Models\User;
use App\Modules\Core\Notifications\StaffAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class Alerts
{
    /** Active users holding a permission who can see the given office. */
    public static function usersWith(string $permission, ?int $officeId = null): Collection
    {
        return User::permission($permission)->where('is_active', true)->get()
            ->filter(fn (User $u) => $officeId === null || $u->canSeeOffice($officeId))->values();
    }

    public static function send(iterable $users, string $type, array $params = [], ?string $url = null): void
    {
        $users = collect($users)->filter()->unique('id');
        if ($users->isNotEmpty()) {
            Notification::send($users, new StaffAlert($type, $params, $url));
        }
    }
}
