<?php

namespace App\Modules\Programmes\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Programmes\Actions\ManageGrants;
use App\Modules\Programmes\Http\Requests\DonorRequest;
use App\Modules\Programmes\Http\Resources\DonorResource;
use App\Modules\Programmes\Models\Donor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Donors: one page with the list and an add / edit form. */
class DonorController extends Controller
{
    public function __construct(private ManageGrants $grants) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('projects.view'), 403);

        return Inertia::render('Grants/Donors', [
            'donors' => DonorResource::collection(Donor::withCount('grants')->orderByDesc('is_active')->orderBy('name')->get()),
            'types' => collect(config('aid.donor_types'))->map(fn ($t) => ['value' => $t, 'label' => __('donor.type.'.$t)]),
            'can' => ['manage' => $request->user()->can('projects.donors.manage')],
        ]);
    }

    public function store(DonorRequest $request): RedirectResponse
    {
        $this->grants->saveDonor(null, $request->validated(), $request->user());

        return back()->with('success', __('messages.saved'));
    }

    public function update(DonorRequest $request, Donor $donor): RedirectResponse
    {
        $this->grants->saveDonor($donor, $request->validated(), $request->user());

        return back()->with('success', __('messages.saved'));
    }
}
