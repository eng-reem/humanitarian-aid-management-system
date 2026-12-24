<?php

namespace App\Modules\Beneficiaries\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Beneficiaries\Enums\EnrolmentStatus;
use App\Modules\Beneficiaries\Http\Resources\EnrolmentResource;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Programmes\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EnrolmentController extends Controller
{
    public static function scoped(Request $request)
    {
        return Enrolment::query()->whereHas('project', fn ($q) => $q->visibleTo($request->user()));
    }

    public function index(Request $request): Response
    {
        abort_unless($request->user()->can('beneficiaries.view'), 403);
        $status = $request->input('status', 'pending_verification');
        $projectId = $request->input('project');

        $enrolments = self::scoped($request)
            ->with(['project', 'household', 'verifier'])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($projectId, fn ($q) => $q->whereHas('project', fn ($p) => $p->where('ulid', $projectId)))
            ->latest()->paginate(25)->withQueryString();

        return Inertia::render('Enrolments/Index', [
            'enrolments' => EnrolmentResource::collection($enrolments),
            'filters' => ['status' => $status, 'project' => $projectId],
            'statuses' => collect(EnrolmentStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => __('enrolment.'.$s->value)]),
            'projects' => Project::visibleTo($request->user())->orderBy('code')->get(['ulid', 'code', 'name']),
            'can' => [
                'verify' => $request->user()->can('beneficiaries.enrolments.verify'),
                'decide' => $request->user()->can('beneficiaries.enrolments.decide'),
            ],
            'currentUserName' => $request->user()->name,
        ]);
    }

    public function verify(Request $request, Enrolment $enrolment, ManageEnrolment $action): RedirectResponse
    {
        $enrolment = self::scoped($request)->findOrFail($enrolment->id);
        $data = $request->validate(['verified' => 'required|boolean', 'note' => 'nullable|string|max:255']);
        $action->verify($enrolment, $request->user(), $data['verified'], $data['note'] ?? null);

        return back()->with('success', __('messages.saved'));
    }

    public function decide(Request $request, Enrolment $enrolment, ManageEnrolment $action): RedirectResponse
    {
        $enrolment = self::scoped($request)->findOrFail($enrolment->id);
        $data = $request->validate(['eligible' => 'required|boolean', 'note' => 'nullable|string|max:255']);
        $action->decide($enrolment, $request->user(), $data['eligible'], $data['note'] ?? null);

        return back()->with('success', __('messages.saved'));
    }
}
