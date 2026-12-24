<?php

namespace App\Modules\DataQuality\Actions;

use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Core\Support\Audit;
use App\Modules\Feedback\Models\FeedbackCase;
use Illuminate\Database\Eloquent\Builder;

/**
 * Retention policy (config aid.retention_months):
 * - a household is erased when it is in no open project, and every project it was in ended
 *   more than the retention period ago (or, never enrolled, it was registered that long ago);
 * - a closed complaint loses the complainant's name and phone after the same period.
 */
class ApplyRetention
{
    public function __construct(private AnonymiseHousehold $anonymise) {}

    public static function cutoff(): \Illuminate\Support\Carbon
    {
        return now()->subMonths((int) config('aid.retention_months'))->startOfDay();
    }

    /** Households whose retention period is over (or will be by $at). */
    public static function dueHouseholds(?\DateTimeInterface $at = null): Builder
    {
        $cutoff = $at ? \Illuminate\Support\Carbon::instance($at)->subMonths((int) config('aid.retention_months')) : self::cutoff();

        return Household::query()->whereNotIn('status', ['anonymised'])
            ->whereDoesntHave('enrolments.project', fn ($p) => $p->where(fn ($q) => $q
                ->whereIn('status', ['pipeline', 'approved', 'active', 'closing'])->orWhere('end_date', '>', $cutoff)))
            ->where(fn ($q) => $q->whereHas('enrolments')->orWhere('created_at', '<', $cutoff));
    }

    public static function dueCases(): Builder
    {
        return FeedbackCase::query()->whereNull('contact_erased_at')->whereNotNull('closed_at')->where('closed_at', '<', self::cutoff())
            ->where(fn ($q) => $q->whereNotNull('complainant_name')->orWhereNotNull('complainant_phone'));
    }

    /** @return array{households: int, cases: int} */
    public function run(bool $dryRun = false): array
    {
        $households = self::dueHouseholds()->get();
        $cases = self::dueCases()->get();
        if ($dryRun) {
            return ['households' => $households->count(), 'cases' => $cases->count()];
        }
        $households->each(fn ($h) => $this->anonymise->handle($h, 'retention'));
        $cases->each(fn ($c) => $c->forceFill(['complainant_name' => null, 'complainant_phone' => null, 'contact_erased_at' => now()])->save());
        if ($households->isNotEmpty() || $cases->isNotEmpty()) {
            Audit::record('retention.applied', null, ['households' => $households->count(), 'cases' => $cases->count()]);
        }

        return ['households' => $households->count(), 'cases' => $cases->count()];
    }
}
