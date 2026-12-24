<?php

namespace App\Modules\Beneficiaries\Queries;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Models\AuditLog;
use App\Modules\Feedback\Models\FeedbackCase;
use App\Modules\Messaging\Models\SmsMessage;
use App\Modules\Monitoring\Models\PdmInterview;

/**
 * Everything that happened to one household, newest first, built from the records
 * themselves. Message texts, survey answers and complaint details are not included;
 * complaints appear only if the viewer may see them.
 */
class HouseholdHistory
{
    public static function for(Household $household, User $user): array
    {
        $events = collect();
        $add = function (?\DateTimeInterface $at, string $type, string $tone, array $params = [], ?string $url = null, ?string $by = null) use ($events) {
            if ($at && $at <= now()) { // demo data can carry future-dated rows
                $events->push(['at' => $at->format(DATE_ATOM), 'type' => $type, 'tone' => $tone, 'params' => $params, 'url' => $url, 'by' => $by]);
            }
        };
        $names = User::pluck('name', 'id');

        $add($household->created_at, 'registered', 'info', ['office' => $household->office?->name], null, $names[$household->registered_by] ?? null);
        AuditLog::where('subject_type', 'Household')->where('subject_id', $household->id)->where('action', 'household.updated')->get()
            ->each(fn ($a) => $add($a->created_at, 'updated', 'muted', ['fields' => collect($a->properties['fields'] ?? [])
                ->map(fn ($f) => __('import.col.'.$f) === 'import.col.'.$f ? $f : __('import.col.'.$f))->join('، ')], null, $names[$a->user_id] ?? null));

        // Members: joined after registration, left (with reason), new head, list completed.
        $memberNames = $household->members()->get()->keyBy('ulid');
        $label = fn ($ulid) => ($m = $memberNames[$ulid] ?? null) ? ($user->can('beneficiaries.pii.view') ? $m->full_name : \App\Modules\Beneficiaries\Http\Resources\HouseholdResource::initials($m->full_name)) : '—';
        AuditLog::where('subject_type', 'Household')->where('subject_id', $household->id)
            ->whereIn('action', ['household.member_added', 'household.member_left', 'household.head_changed', 'household.members_completed'])->get()
            ->each(fn ($a) => $add($a->created_at, str_replace('household.', '', $a->action), $a->action === 'household.member_left' ? 'bad' : 'info', [
                'name' => $label($a->properties['member'] ?? null),
                'reason' => isset($a->properties['reason']) ? __('member_left.'.$a->properties['reason']) : '',
            ], null, $names[$a->user_id] ?? null));

        foreach ($household->enrolments()->with('project')->get() as $e) {
            $p = ['project' => $e->project->code];
            $add($e->created_at, 'enrolment_requested', 'muted', $p);
            $add($e->verified_at, $e->status->value === 'not_verified' ? 'enrolment_not_verified' : 'enrolment_verified', 'info', $p, null, $names[$e->verified_by] ?? null);
            $add($e->decided_at, $e->status->value === 'eligible' ? 'enrolment_eligible' : 'enrolment_not_eligible', $e->status->value === 'eligible' ? 'good' : 'bad', $p, null, $names[$e->decided_by] ?? null);
        }

        foreach ($household->receipts()->with('distribution')->get() as $r) {
            $d = $r->distribution;
            $p = ['code' => $d->code, 'item' => __('modality.'.$d->modality->value), 'location' => $d->location];
            $url = "/distributions/{$d->ulid}";
            $add($r->created_at, 'listed', 'muted', $p + ['date' => $d->planned_date->toDateString()], $url);
            $add($r->received_at, 'received', 'good', $p + ['proxy' => $r->proxy_name ? 1 : 0], $url, $names[$r->received_by] ?? null);
            if ($r->status->value === 'absent') {
                $add($d->closed_at, 'absent', 'bad', $p, $url);
            }
        }

        SmsMessage::where('household_id', $household->id)->with('distribution')->get()
            ->each(fn ($m) => $add($m->sent_at ?? $m->created_at, 'sms_'.$m->template, $m->status === 'failed' ? 'bad' : 'muted', ['code' => $m->distribution?->code, 'status' => __('sms.status.'.$m->status)]));

        FeedbackCase::visibleTo($user)->where('household_id', $household->id)->get()
            ->each(fn ($c) => $add($c->created_at, 'feedback', $c->sensitivity === 'normal' ? 'info' : 'bad',
                ['reference' => $c->reference, 'category' => __('category.'.$c->category), 'status' => __('fstatus.'.$c->status->value)], "/feedback/{$c->ulid}"));

        PdmInterview::where('household_id', $household->id)->whereIn('status', ['completed', 'unreachable', 'refused'])->with('survey.distribution')->get()
            ->each(fn ($i) => $add($i->completed_at ?? $i->updated_at, 'pdm_'.$i->status, 'muted', ['code' => $i->survey->distribution->code]));

        \App\Modules\Coordination\Models\PartnerAssistance::with('import')->where('household_id', $household->id)->get()
            ->each(fn ($p) => $add($p->assisted_on, 'partner_assisted', 'info', ['partner' => $p->import->partner_name, 'type' => __('coord.type.'.$p->assistance_type)]));

        if ($household->anonymised_at) {
            $add($household->anonymised_at, 'anonymised_'.$household->anonymised_reason, 'bad');
        }
        if ($household->status === 'duplicate') {
            $add($household->updated_at, 'marked_duplicate', 'bad', ['reference' => Household::whereKey($household->duplicate_of_id)->value('reference')]);
        }

        return $events->sortByDesc('at')->values()->all();
    }
}
