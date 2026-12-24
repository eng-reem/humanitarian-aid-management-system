<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Queries\DashboardKpis;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $kpis = DashboardKpis::for($request->user());
        $canView = $request->user()->can('reports.view');
        $feedback = $request->user()->can('feedback.statistics.view') ? $kpis->feedback() : null;

        return Inertia::render('Dashboard', ($canView ? [
            'summary' => $kpis->summary(),
            'monthly' => $kpis->monthly(),
            'governorates' => $kpis->byGovernorate(),
            'projects' => $kpis->projects(),
        ] : ['summary' => null]) + ['feedback' => $feedback]);
    }
}
