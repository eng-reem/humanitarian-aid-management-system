<?php

namespace App\Modules\Beneficiaries\Actions;

use App\Models\User;
use App\Modules\Beneficiaries\Enums\EnrolmentStatus;
use App\Modules\Beneficiaries\Models\Enrolment;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Project;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Two-step eligibility (BEN-R7): a field officer verifies, a manager decides,
 * and the decider must be a different person from the verifier (SOD-1).
 */
class ManageEnrolment
{
    public function enrol(Project $project, Household $household): Enrolment
    {
        if ($project->status !== ProjectStatus::Active) {
            throw new BusinessRuleException('project_not_active');
        }
        if ($household->status !== 'active') {
            throw new BusinessRuleException('enrolment_not_allowed');
        }
        if (Enrolment::where('project_id', $project->id)->where('household_id', $household->id)->exists()) {
            throw new BusinessRuleException('already_enrolled');
        }
        $enrolment = Enrolment::create(['project_id' => $project->id, 'household_id' => $household->id, 'status' => EnrolmentStatus::PendingVerification]);
        Audit::record('enrolment.requested', $enrolment);

        return $enrolment;
    }

    public function verify(Enrolment $enrolment, User $user, bool $verified, ?string $note = null): Enrolment
    {
        if (! $user->allows('beneficiaries.enrolments.verify', 'beneficiaries:write')) {
            throw new AuthorizationException;
        }
        if ($enrolment->status !== EnrolmentStatus::PendingVerification) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        $enrolment->update([
            'status' => $verified ? EnrolmentStatus::Verified : EnrolmentStatus::NotVerified,
            'verified_by' => $user->id, 'verified_at' => now(), 'decision_note' => $note,
        ]);
        Audit::record('enrolment.verified', $enrolment, ['result' => $enrolment->status->value]);

        return $enrolment;
    }

    public function decide(Enrolment $enrolment, User $user, bool $eligible, ?string $note = null): Enrolment
    {
        if (! $user->allows('beneficiaries.enrolments.decide', 'beneficiaries:write')) {
            throw new AuthorizationException;
        }
        if ($enrolment->status !== EnrolmentStatus::Verified) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        if ($enrolment->verified_by === $user->id) {
            throw new BusinessRuleException('separation_of_duties_violation');
        }
        if (! $eligible && ! $note) {
            throw new BusinessRuleException('reason_required');
        }
        $enrolment->update([
            'status' => $eligible ? EnrolmentStatus::Eligible : EnrolmentStatus::Ineligible,
            'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note ?? $enrolment->decision_note,
        ]);
        Audit::record('enrolment.decided', $enrolment, ['result' => $enrolment->status->value]);

        return $enrolment;
    }
}
