<?php

namespace App\Modules\Distributions\Http\Controllers;

use App\Models\User;
use App\Modules\Distributions\Enums\RecipientStatus;
use App\Modules\Distributions\Models\Distribution;
use Illuminate\Auth\Access\AuthorizationException;

/** Shared checks for the web and API distribution controllers. */
trait DistributionAccess
{
    protected function inScope(User $user, Distribution $distribution): void
    {
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id), 404);
    }

    protected function need(User $user, string $permission, string $ability): void
    {
        if (! $user->allows($permission, $ability)) {
            throw new AuthorizationException;
        }
    }

    protected function withStats($query)
    {
        return $query->withCount([
            'recipients',
            'recipients as received_count' => fn ($q) => $q->where('status', RecipientStatus::Received),
            'recipients as absent_count' => fn ($q) => $q->where('status', RecipientStatus::Absent),
        ]);
    }
}
