<?php

namespace App\Modules\Reporting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Reporting\Queries\MapData;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MapController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless($request->user()->can('reports.view'), 403);
        $by = $request->input('by') === 'origin' ? 'origin' : 'current';

        return Inertia::render('Map/Index', [
            'points' => MapData::for($request->user(), $by),
            'by' => $by,
            'centre' => config('aid_geo.centre'),
            'inaccessible' => collect(config('aid.inaccessible_governorates'))->map(fn ($g) => __('governorate.'.$g))->values(),
            'minCount' => MapData::MIN_COUNT,
        ]);
    }
}
