<?php

namespace App\Modules\Monitoring\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Beneficiaries\Http\Resources\HouseholdResource;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Monitoring\Actions\ManageSurvey;
use App\Modules\Monitoring\Models\PdmInterview;
use App\Modules\Monitoring\Models\PdmSurvey;
use App\Modules\Monitoring\Queries\SurveyResults;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class MonitoringController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->can('monitoring.view') || $user->can('monitoring.collect'), 403);
        $surveys = PdmSurvey::with(['distribution.project'])
            ->whereHas('distribution.project', fn ($p) => $p->whereIn('office_id', $user->projectOfficeIds()))
            ->latest('id')->paginate(20);
        // One query for the interviews of every survey on the page, not one per survey.
        $interviews = $this->scoped(PdmInterview::query()->whereIn('survey_id', $surveys->pluck('id')), $user)
            ->get(['survey_id', 'status', 'answers'])->groupBy('survey_id');
        $surveys = $surveys->through(function (PdmSurvey $s) use ($interviews) {
            $results = SurveyResults::fromCollection($interviews->get($s->id, collect()));

            return ['id' => $s->ulid, 'status' => $s->status, 'due_date' => $s->due_date->toDateString(),
                'distribution' => ['id' => $s->distribution->ulid, 'code' => $s->distribution->code, 'modality' => __('modality.'.$s->distribution->modality->value)],
                'project' => $s->distribution->project->code, 'results' => $results];
        });

        return Inertia::render('Monitoring/Index', [
            'surveys' => $surveys,
            'myPending' => $this->scoped(PdmInterview::whereIn('status', ['pending', 'unreachable'])->where('attempts', '<', ManageSurvey::MAX_ATTEMPTS)
                ->whereHas('survey', fn ($s) => $s->where('status', 'open')), $user)->count(),
        ]);
    }

    public function store(Request $request, Distribution $distribution, ManageSurvey $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canSeeProjectOffice($distribution->project->office_id), 404);
        abort_unless($user->can('monitoring.manage'), 403);
        $size = $request->validate(['sample_size' => ['nullable', 'integer', 'min:5', 'max:200']])['sample_size'] ?? null;
        $survey = $action->create($distribution, $user, $size);

        return to_route('monitoring.show', $survey)->with('success', __('pdm.created', ['count' => $survey->sample_size]));
    }

    public function show(Request $request, PdmSurvey $survey): Response
    {
        $user = $this->authorizeSurvey($request, $survey);
        $survey->load('distribution.project');
        $interviews = $this->scoped($survey->interviews()->with(['household.office', 'interviewer']), $user)->orderByRaw("case status when 'pending' then 0 when 'unreachable' then 1 else 2 end")->orderBy('id')
            ->paginate(30)->through(fn (PdmInterview $i) => [
                'id' => $i->ulid, 'status' => $i->status, 'status_label' => __('pdm.status.'.$i->status), 'attempts' => $i->attempts,
                'household' => ['id' => $i->household->ulid, 'reference' => $i->household->reference, 'office' => $i->household->office->name],
                'interviewer' => $i->interviewer?->name, 'completed_at' => $i->completed_at?->toIso8601String(),
                'can_interview' => $survey->status === 'open' && $user->can('monitoring.collect') && in_array($i->status, ['pending', 'unreachable'], true) && $i->attempts < ManageSurvey::MAX_ATTEMPTS,
            ]);
        $canManage = $user->can('monitoring.manage');

        return Inertia::render('Monitoring/Show', [
            'survey' => ['id' => $survey->ulid, 'status' => $survey->status, 'sample_size' => $survey->sample_size, 'due_date' => $survey->due_date->toDateString(),
                'distribution' => ['id' => $survey->distribution->ulid, 'code' => $survey->distribution->code, 'title' => $survey->distribution->title,
                    'modality' => __('modality.'.$survey->distribution->modality->value)], 'project' => $survey->distribution->project->code],
            'results' => SurveyResults::from($this->scoped($survey->interviews(), $user)),
            'interviews' => $interviews,
            // Free-text comments may hold personal details: managers only.
            'comments' => $canManage ? $this->scoped($survey->interviews(), $user)->whereNotNull('comment')->latest('completed_at')->limit(50)->get()
                ->map(fn ($i) => ['text' => $i->comment, 'satisfaction' => $i->answers['satisfaction'] ?? null])->filter(fn ($c) => $c['text'])->values() : [],
            'can' => ['close' => $canManage && $survey->status === 'open'],
        ]);
    }

    public function interview(Request $request, PdmInterview $interview): Response
    {
        $user = $this->authorizeInterview($request, $interview);
        $h = $interview->household;
        $pii = $user->can('beneficiaries.pii.view');
        Audit::record('pdm.contact_viewed', $interview);
        $distribution = $interview->survey->distribution;
        $recipient = $interview->recipient_id ? \App\Modules\Distributions\Models\DistributionRecipient::find($interview->recipient_id) : null;

        return Inertia::render('Monitoring/Interview', [
            'interview' => ['id' => $interview->ulid, 'status' => $interview->status, 'attempts' => $interview->attempts, 'max_attempts' => ManageSurvey::MAX_ATTEMPTS, 'survey' => $interview->survey->ulid],
            'household' => ['reference' => $h->reference, 'head_name' => $pii ? $h->head_name : HouseholdResource::mask($h->head_name),
                'phone' => $pii ? $h->phone : HouseholdResource::mask($h->phone), 'size' => $h->size,
                'location' => __('locality.'.$h->current_locality).' · '.__('governorate.'.$h->current_governorate)],
            'distribution' => ['code' => $distribution->code, 'modality' => __('modality.'.$distribution->modality->value), 'date' => $distribution->planned_date->toDateString(),
                'location' => $distribution->location, 'entitlement' => $distribution->modality->value === 'cash' ? $recipient?->amount : $recipient?->quantity,
                'cash' => $distribution->modality->value === 'cash'],
            'questions' => collect(PdmInterview::QUESTIONS)->map(fn ($answers, $q) => ['key' => $q, 'label' => __('pdm.q.'.$q),
                'answers' => collect($answers)->map(fn ($a) => ['value' => $a, 'label' => __("pdm.a.{$q}.{$a}")])->values()])->values(),
        ]);
    }

    public function record(Request $request, PdmInterview $interview, ManageSurvey $action): RedirectResponse
    {
        $user = $this->authorizeInterview($request, $interview);
        $outcome = $request->validate(['outcome' => ['required', Rule::in(['completed', 'unreachable', 'refused'])]])['outcome'];
        $rules = ['method' => ['required', Rule::in(['phone', 'visit'])], 'comment' => ['nullable', 'string', 'max:1000'], 'payment_details' => ['nullable', 'string', 'max:1000']];
        if ($outcome === 'completed') {
            foreach (PdmInterview::QUESTIONS as $q => $allowed) {
                $rules["answers.{$q}"] = ['required', Rule::in($allowed)];
            }
        }
        $action->record($interview, $outcome, $request->validate($rules), $user);
        $next = $this->scoped($interview->survey->interviews()->whereIn('status', ['pending'])->where('id', '!=', $interview->id), $user)->orderBy('id')->first();

        return ($next ? to_route('monitoring.interview', $next) : to_route('monitoring.show', $interview->survey))
            ->with('success', __('pdm.saved.'.$outcome));
    }

    public function close(Request $request, PdmSurvey $survey, ManageSurvey $action): RedirectResponse
    {
        $this->authorizeSurvey($request, $survey);
        abort_unless($request->user()->can('monitoring.manage'), 403);
        $action->close($survey);

        return back()->with('success', __('pdm.closed'));
    }

    /** Field staff see only the households their office serves. */
    private function scoped($query, $user)
    {
        return $query->whereHas('household', fn ($h) => $h->whereIn('office_id', $user->visibleOfficeIds()));
    }

    private function authorizeSurvey(Request $request, PdmSurvey $survey)
    {
        $user = $request->user();
        abort_unless($user->can('monitoring.view') || $user->can('monitoring.collect'), 403);
        abort_unless($user->canSeeProjectOffice($survey->distribution->project->office_id), 404);

        return $user;
    }

    private function authorizeInterview(Request $request, PdmInterview $interview)
    {
        $user = $request->user();
        abort_unless($user->canSeeOffice($interview->household->office_id), 404);
        abort_unless($user->can('monitoring.collect'), 403);

        return $user;
    }
}
