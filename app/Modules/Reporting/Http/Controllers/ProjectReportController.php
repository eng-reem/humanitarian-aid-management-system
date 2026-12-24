<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Support\Audit;
use App\Modules\Programmes\Http\Resources\ProjectResource;
use App\Modules\Programmes\Models\Project;
use App\Modules\Reporting\Queries\ProjectReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectReportController extends Controller
{
    public function __invoke(Request $request, Project $project): Response
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($project->office_id), 404);
        abort_unless($user->can('reports.view'), 403);
        $dates = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $from = CarbonImmutable::parse($dates['from'] ?? $project->start_date ?? now()->subYear());
        $to = CarbonImmutable::parse($dates['to'] ?? min(now(), $project->end_date ?? now()));
        Audit::record('report.project_viewed', $project, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return Inertia::render('Projects/Report', [
            'project' => new ProjectResource($project->load(['office', 'allocations.grant.donor'])),
            'funding' => \App\Modules\Programmes\Actions\ManageGrants::funding($project),
            'report' => ProjectReport::build($project, $user, $from, $to),
            'organisation' => config('app.name'),
        ]);
    }
}
