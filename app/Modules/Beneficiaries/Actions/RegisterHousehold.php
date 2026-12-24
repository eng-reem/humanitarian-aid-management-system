<?php

namespace App\Modules\Beneficiaries\Actions;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use App\Modules\Organisation\Models\Office;
use Illuminate\Support\Facades\DB;

class RegisterHousehold
{
    public function __construct(private BlindIndex $index, private ManageMembers $members) {}

    /**
     * Possible duplicates: same phone or same national ID (exact blind-index match).
     * Returns references only, never personal data.
     */
    public function duplicatesOf(?string $phone, ?string $nationalId, ?int $ignoreId = null): array
    {
        $phoneHash = $this->index->hash('ben.phone', BlindIndex::normalisePhone($phone));
        $idHash = $this->index->hash('ben.national_id', BlindIndex::normaliseId($nationalId));
        if (! $phoneHash && ! $idHash) {
            return [];
        }

        return Household::query()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(fn ($q) => $q->when($phoneHash, fn ($q) => $q->orWhere('phone_index', $phoneHash))
                ->when($idHash, fn ($q) => $q->orWhere('national_id_index', $idHash)))
            ->pluck('reference')->all();
    }

    public function create(array $data, int $userId): Household
    {
        if (empty($data['consent'])) {
            throw new BusinessRuleException('consent_required');
        }
        $duplicates = $this->duplicatesOf($data['phone'] ?? null, $data['national_id'] ?? null);
        if ($duplicates && empty($data['confirm_not_duplicate'])) {
            throw new BusinessRuleException('possible_duplicate', __('errors.possible_duplicate').' '.implode(', ', $duplicates));
        }

        return DB::transaction(function () use ($data, $userId, $duplicates) {
            $office = Office::findOrFail($data['office_id']);
            // With a member list the counts are computed from it; without one (API, import) they are as typed.
            $members = $data['members'] ?? null;
            $household = Household::create(collect($data)->except(['consent', 'confirm_not_duplicate', 'members'])->all() + ($members !== null ? ['size' => 1] : []) + ['members_recorded' => false] + [
                'reference' => 'HH-TMP-'.uniqid(),
                'status' => 'active',
                'vulnerability_score' => Household::scoreFor($data),
                'consent_given_at' => now(),
                'registered_by' => $userId,
            ]);
            $household->update(['reference' => sprintf('HH-%s-%06d', config('aid.code_prefix'), $household->id)]);
            $this->members->syncHead($household);
            if ($members !== null) {
                $this->members->addInitial($household, $members);
            }
            Audit::record('household.registered', $household, $duplicates ? ['duplicate_override' => $duplicates] : []);

            return $household;
        });
    }

    public function update(Household $household, array $data): Household
    {
        $counts = ['size', 'females', 'males', 'children_under_5', 'elderly', 'disabled_members'];
        // Counts of a household with a complete member list are computed, never typed.
        $household->fill(collect($data)->except(['consent', 'confirm_not_duplicate', 'members', ...($household->members_recorded ? $counts : [])])->all());
        if ($household->displacement_status === 'resident' && $household->isDirty('displacement_status')) {
            $household->shelter_type = $data['shelter_type'] ?? 'own_home';
            $household->shelter_name = null;
        }
        $household->vulnerability_score = Household::scoreFor($household->getAttributes() + $data);
        $household->save();
        if ($household->wasChanged(['head_name', 'head_gender', 'head_birth_year'])) {
            $this->members->syncHead($household);
            $this->members->recount($household);
        }
        Audit::record('household.updated', $household, ['fields' => array_values(array_diff(array_keys($household->getChanges()), ['updated_at']))]);

        return $household;
    }
}
