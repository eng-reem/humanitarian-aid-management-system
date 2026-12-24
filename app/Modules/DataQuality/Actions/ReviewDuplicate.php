<?php

namespace App\Modules\DataQuality\Actions;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use Illuminate\Support\Facades\DB;

/**
 * Reviewer decisions. Confirming keeps one household and marks the other as
 * "duplicate" (excluded from lists and counts). Nothing is deleted: history stays,
 * and the decision can be undone.
 */
class ReviewDuplicate
{
    public function notDuplicate(DuplicateCandidate $candidate, User $user, ?string $note): void
    {
        $this->pending($candidate);
        $candidate->update(['status' => 'not_duplicate', 'decided_by' => $user->id, 'decided_at' => now(), 'note' => $note]);
        Audit::record('data_quality.not_duplicate', $candidate);
    }

    public function confirm(DuplicateCandidate $candidate, Household $keep, User $user, ?string $note): void
    {
        $this->pending($candidate);
        if (! in_array($keep->id, [$candidate->household_a_id, $candidate->household_b_id], true)) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        $duplicateId = $keep->id === $candidate->household_a_id ? $candidate->household_b_id : $candidate->household_a_id;

        DB::transaction(function () use ($candidate, $keep, $duplicateId, $user, $note) {
            Household::whereKey($duplicateId)->update(['status' => 'duplicate', 'duplicate_of_id' => $keep->id]);
            $candidate->update(['status' => 'confirmed', 'kept_household_id' => $keep->id, 'decided_by' => $user->id, 'decided_at' => now(), 'note' => $note]);
            Audit::record('data_quality.duplicate_confirmed', $candidate, ['kept' => $keep->id, 'duplicate' => $duplicateId]);
        });
    }

    public function undo(DuplicateCandidate $candidate, User $user): void
    {
        if ($candidate->status === 'pending') {
            throw new BusinessRuleException('invalid_state_transition');
        }
        DB::transaction(function () use ($candidate) {
            if ($candidate->status === 'confirmed') {
                $duplicateId = $candidate->kept_household_id === $candidate->household_a_id ? $candidate->household_b_id : $candidate->household_a_id;
                Household::whereKey($duplicateId)->where('status', 'duplicate')->update(['status' => 'active', 'duplicate_of_id' => null]);
            }
            $candidate->update(['status' => 'pending', 'kept_household_id' => null, 'decided_by' => null, 'decided_at' => null, 'note' => null]);
            Audit::record('data_quality.decision_undone', $candidate);
        });
    }

    private function pending(DuplicateCandidate $candidate): void
    {
        if ($candidate->status !== 'pending') {
            throw new BusinessRuleException('invalid_state_transition');
        }
    }
}
