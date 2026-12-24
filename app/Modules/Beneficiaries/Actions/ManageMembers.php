<?php

namespace App\Modules\Beneficiaries\Actions;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Beneficiaries\Models\HouseholdMember;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use Illuminate\Support\Facades\DB;

/**
 * The member list of a household, shared by the web and the API.
 * - The head is a member too, kept in step with the household's head fields.
 * - Once the list is complete (members_recorded), the household counts are computed from the
 *   members still living in it, never typed (BR-X-Q3), and the vulnerability score follows.
 * - Nobody is deleted: a member who leaves keeps their row with a date and a reason (BR-BEN-8, BR-X-U3).
 */
class ManageMembers
{
    public const CHILD_UNDER = 5;

    public const ELDERLY_FROM = 60;

    /** Creates or updates the head member from the household's head fields. */
    public function syncHead(Household $household): HouseholdMember
    {
        $head = $household->members()->where('is_head', true)->first() ?? new HouseholdMember(['household_id' => $household->id, 'is_head' => true, 'relationship' => 'head']);
        $head->fill(['full_name' => $household->head_name, 'sex' => $household->head_gender, 'birth_year' => $household->head_birth_year])->save();

        return $head;
    }

    /** Members given at registration (everyone except the head). Marks the list complete. */
    public function addInitial(Household $household, array $members): void
    {
        foreach ($members as $m) {
            $household->members()->create(self::fields($m));
        }
        $household->members_recorded = true;
        $this->recount($household);
    }

    public function add(Household $household, array $data, int $userId): HouseholdMember
    {
        $this->ensureEditable($household);

        return DB::transaction(function () use ($household, $data, $userId) {
            $member = $household->members()->create(self::fields($data));
            $this->recount($household);
            Audit::record('household.member_added', $household, ['member' => $member->ulid, 'relationship' => $member->relationship], $userId);

            return $member;
        });
    }

    public function update(Household $household, HouseholdMember $member, array $data, int $userId): HouseholdMember
    {
        $this->ensureEditable($household);

        return DB::transaction(function () use ($household, $member, $data, $userId) {
            $member->fill(self::fields($data, $member->is_head));
            $changed = array_keys($member->getDirty());
            $member->save();
            if ($member->is_head) {
                // The head's name, sex and birth year also live on the household (lists, search, duplicates).
                $household->forceFill(['head_name' => $member->full_name, 'head_gender' => $member->sex, 'head_birth_year' => $member->birth_year]);
            }
            $this->recount($household);
            Audit::record('household.member_updated', $household, ['member' => $member->ulid, 'fields' => $changed], $userId);

            return $member;
        });
    }

    public function leave(Household $household, HouseholdMember $member, string $reason, string $date, int $userId): void
    {
        $this->ensureEditable($household);
        if ($member->is_head) {
            throw new BusinessRuleException('head_cannot_leave');
        }
        if ($member->left_at) {
            throw new BusinessRuleException('member_already_left');
        }
        DB::transaction(function () use ($household, $member, $reason, $date, $userId) {
            $member->update(['left_at' => $date, 'left_reason' => $reason]);
            $this->recount($household);
            Audit::record('household.member_left', $household, ['member' => $member->ulid, 'reason' => $reason], $userId);
        });
    }

    /** Another member becomes head (for example after the head died or left). The old head stays a member. */
    public function makeHead(Household $household, HouseholdMember $member, string $formerHeadRelationship, int $userId): void
    {
        $this->ensureEditable($household);
        if ($member->is_head || $member->left_at) {
            throw new BusinessRuleException('invalid_state_transition');
        }
        if ($member->age() < 14) {
            throw new BusinessRuleException('head_too_young');
        }
        DB::transaction(function () use ($household, $member, $formerHeadRelationship, $userId) {
            $wasRelationship = $member->relationship;
            $household->members()->where('is_head', true)->update(['is_head' => false, 'relationship' => $formerHeadRelationship]);
            $member->update(['is_head' => true, 'relationship' => 'head']);
            // Relationships are to the head: when a son or daughter takes over, their brothers and sisters
            // become siblings and the other parent a parent. Other cases are left for staff to correct.
            if ($wasRelationship === 'child') {
                $others = $household->members()->whereKeyNot($member->id)->where('is_head', false)->whereNull('left_at');
                (clone $others)->where('relationship', 'child')->update(['relationship' => 'sibling']);
                (clone $others)->where('relationship', 'spouse')->update(['relationship' => 'parent']);
            }
            $household->forceFill(['head_name' => $member->full_name, 'head_gender' => $member->sex, 'head_birth_year' => $member->birth_year]);
            $this->recount($household);
            Audit::record('household.head_changed', $household, ['member' => $member->ulid], $userId);
        });
    }

    /** For a household registered with counts only: from now on its counts come from the list. */
    public function complete(Household $household, int $userId): void
    {
        $this->ensureEditable($household);
        $before = $household->only(['size', 'females', 'males', 'children_under_5', 'elderly', 'disabled_members']);
        $household->members_recorded = true;
        $this->recount($household);
        Audit::record('household.members_completed', $household, ['counts_before' => $before], $userId);
    }

    /** Counts from the members living in the household now (only once the list is complete). */
    public function recount(Household $household): void
    {
        if ($household->members_recorded) {
            $household->forceFill(self::countsOf($household->members()->active()->get()));
        }
        $household->vulnerability_score = Household::scoreFor($household->getAttributes());
        $household->save();
    }

    public static function countsOf(iterable $members): array
    {
        $members = collect($members);
        $year = now()->year;

        return [
            'size' => $members->count(),
            'females' => $members->where('sex', 'f')->count(),
            'males' => $members->where('sex', 'm')->count(),
            'children_under_5' => $members->filter(fn ($m) => $year - $m->birth_year < self::CHILD_UNDER)->count(),
            'elderly' => $members->filter(fn ($m) => $year - $m->birth_year >= self::ELDERLY_FROM)->count(),
            'disabled_members' => $members->where('disability', true)->count(),
        ];
    }

    private function ensureEditable(Household $household): void
    {
        if ($household->status === 'anonymised') {
            throw new BusinessRuleException('household_anonymised');
        }
    }

    private static function fields(array $m, bool $isHead = false): array
    {
        $out = [
            'full_name' => trim($m['full_name']),
            'sex' => $m['sex'],
            'birth_year' => (int) $m['birth_year'],
            'disability' => (bool) ($m['disability'] ?? false),
            'chronic_illness' => (bool) ($m['chronic_illness'] ?? false),
            'pregnant_or_lactating' => ($m['sex'] ?? null) === 'f' && (bool) ($m['pregnant_or_lactating'] ?? false),
        ];
        if (! $isHead) {
            $out['relationship'] = $m['relationship'];
        }

        return $out;
    }
}
