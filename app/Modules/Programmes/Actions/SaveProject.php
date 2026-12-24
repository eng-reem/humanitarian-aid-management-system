<?php

namespace App\Modules\Programmes\Actions;

use App\Modules\Core\Support\Audit;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Models\Project;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates a project. Called by both the web and the API controller,
 * so the rules live here once (ADR-0011).
 */
class SaveProject
{
    public function create(array $data, int $userId): Project
    {
        return DB::transaction(function () use ($data, $userId) {
            $office = Office::findOrFail($data['office_id']);
            $year = substr($data['start_date'], 0, 4);
            $prefix = sprintf('GRI-%s-%s-', config('aid.code_prefix'), $year);
            $next = Project::where('code', 'like', $prefix.'%')->count() + 1;

            $project = Project::create($data + [
                'code' => $prefix.str_pad((string) $next, 3, '0', STR_PAD_LEFT),
                'currency' => config('aid.currency'),
                'status' => 'pipeline',
                'created_by' => $userId,
            ]);
            Audit::record('project.created', $project);

            return $project;
        });
    }

    public function update(Project $project, array $data): Project
    {
        $project->update($data);
        Audit::record('project.updated', $project, ['fields' => array_keys($project->getChanges())]);

        return $project;
    }
}
