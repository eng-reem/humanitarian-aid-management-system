<?php

namespace App\Modules\Distributions\Actions;

use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Distributions\Enums\DistributionStatus;
use App\Modules\Distributions\Enums\Modality;
use App\Modules\Distributions\Models\Distribution;
use App\Modules\Programmes\Enums\ProjectStatus;
use App\Modules\Programmes\Models\Project;
use Illuminate\Support\Carbon;

class SaveDistribution
{
    public function create(Project $project, array $data, int $userId): Distribution
    {
        $this->guard($project, $data);
        $year = Carbon::parse($data['planned_date'])->year;
        $prefix = sprintf('DST-%s-%d-', config('aid.code_prefix'), $year);
        $next = Distribution::where('code', 'like', $prefix.'%')->count() + 1;

        $distribution = $project->distributions()->create($this->normalise($data) + [
            'code' => $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT),
            'status' => DistributionStatus::Draft,
            'created_by' => $userId,
        ]);
        Audit::record('distribution.created', $distribution);

        return $distribution;
    }

    public function update(Distribution $distribution, array $data): Distribution
    {
        if (! in_array($distribution->status, [DistributionStatus::Draft, DistributionStatus::Planned], true)) {
            throw new BusinessRuleException('distribution_locked');
        }
        if ($distribution->status === DistributionStatus::Planned && isset($data['modality']) && $data['modality'] !== $distribution->modality->value) {
            throw new BusinessRuleException('distribution_locked');
        }
        $this->guard($distribution->project, $data + $distribution->only(['planned_date']));
        $distribution->update($this->normalise($data + ['modality' => $distribution->modality->value]));
        Audit::record('distribution.updated', $distribution);

        return $distribution;
    }

    private function guard(Project $project, array $data): void
    {
        if ($project->status !== ProjectStatus::Active) {
            throw new BusinessRuleException('project_not_active');
        }
        $date = Carbon::parse($data['planned_date']);
        if ($date->lt($project->start_date) || $date->gt($project->end_date)) {
            throw new BusinessRuleException('date_outside_project');
        }
    }

    /** In-kind distributions carry a quantity; cash carries an amount and a code expiry. */
    private function normalise(array $data): array
    {
        $modality = Modality::from($data['modality']);
        if ($modality->isInKind()) {
            $data['cash_amount'] = null;
            $data['currency'] = null;
        } else {
            $data['items_per_household'] = null;
            $data['currency'] = config('aid.currency');
        }

        if (array_key_exists('target_governorate', $data)) {
            $data['target_governorate'] = $data['target_governorate'] ?: null;
            $data['target_localities'] = $data['target_governorate'] && ! empty($data['target_localities']) ? array_values($data['target_localities']) : null;
        }

        return $data;
    }
}
