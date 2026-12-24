<?php

namespace App\Modules\Programmes\Policies;

use App\Models\User;
use App\Modules\Programmes\Models\Project;

class ProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->allows('projects.view', 'projects:read');
    }

    public function view(User $user, Project $project): bool
    {
        return $this->viewAny($user) && $user->canSeeProjectOffice($project->office_id);
    }

    public function create(User $user): bool
    {
        return $user->allows('projects.create', 'projects:write');
    }

    public function update(User $user, Project $project): bool
    {
        return $user->allows('projects.update', 'projects:write')
            && $user->canSeeOffice($project->office_id)
            && $project->status->isEditable();
    }
}
