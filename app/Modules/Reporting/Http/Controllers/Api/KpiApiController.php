<?php

namespace App\Modules\Reporting\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Queries\DashboardKpis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KpiApiController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        abort_unless($request->user()->allows('reports.view', 'reports:read'), 403);
        $kpis = DashboardKpis::for($request->user());

        return response()->json(['data' => $kpis->summary() + ['monthly' => $kpis->monthly(), 'by_governorate' => $kpis->byGovernorate()]]);
    }
}
