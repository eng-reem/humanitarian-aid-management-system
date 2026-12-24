<?php

namespace App\Modules\Coordination\Actions;

use App\Models\User;
use App\Modules\Beneficiaries\Models\Household;
use App\Modules\Coordination\Models\PartnerAssistance;
use App\Modules\Coordination\Models\PartnerImport;
use App\Modules\Coordination\Support\CoordinationHash;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Export: who we assisted in a period, as (hash, type, date). Import: the same from a partner,
 * matched to our households by hash. Neither file ever holds a name or a plain ID number.
 */
class ExchangeLists
{
    public const HEADINGS = ['id_hash', 'assistance_type', 'assisted_on'];

    public const MAX_ROWS = 50000;

    /** @return array<int, array{0: string, 1: string, 2: string}> */
    public function exportRows(User $user, Carbon $from, Carbon $to): array
    {
        if (! CoordinationHash::enabled()) {
            throw new BusinessRuleException('coordination_key_missing');
        }
        $rows = DB::table('distribution_recipients as r')
            ->join('distributions as d', 'd.id', '=', 'r.distribution_id')
            ->join('households as h', 'h.id', '=', 'r.household_id')
            ->where('r.status', 'received')->whereNotNull('h.coordination_hash')
            ->whereIn('h.office_id', $user->visibleOfficeIds())
            ->whereBetween('r.received_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->orderBy('r.received_at')
            ->get(['h.coordination_hash', 'd.modality', 'r.received_at'])
            ->map(fn ($r) => [$r->coordination_hash, CoordinationHash::typeOf($r->modality), substr((string) $r->received_at, 0, 10)])
            ->all();
        Audit::record('coordination.exported', null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'rows' => count($rows)]);

        return $rows;
    }

    public function import(string $path, string $partner, User $user): PartnerImport
    {
        if (! CoordinationHash::enabled()) {
            throw new BusinessRuleException('coordination_key_missing');
        }
        $handle = fopen($path, 'r');
        $first = fgets($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', $h))), str_getcsv((string) $first, $delimiter));
        if (array_slice($header, 0, 3) !== self::HEADINGS) {
            throw new BusinessRuleException('coordination_bad_file');
        }
        $valid = [];
        $rejected = 0;
        while (($line = fgetcsv($handle, 0, $delimiter)) !== false) {
            if ($line === [null]) {
                continue;
            }
            [$hash, $type, $date] = array_map('trim', array_pad($line, 3, ''));
            $hash = strtolower($hash);
            if (! preg_match('/^[0-9a-f]{64}$/', $hash) || ! in_array($type, PartnerAssistance::TYPES, true) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || strtotime($date) === false) {
                $rejected++;

                continue;
            }
            $valid[] = [$hash, $type, $date];
            if (count($valid) > self::MAX_ROWS) {
                throw new BusinessRuleException('coordination_too_many_rows');
            }
        }
        fclose($handle);

        return DB::transaction(function () use ($valid, $rejected, $partner, $user) {
            $owners = Household::whereIn('coordination_hash', array_unique(array_column($valid, 0)))->pluck('id', 'coordination_hash');
            $import = PartnerImport::create(['partner_name' => $partner, 'rows' => count($valid), 'rejected' => $rejected,
                'matched' => 0, 'imported_by' => $user->id]);
            foreach (array_chunk($valid, 1000) as $chunk) {
                PartnerAssistance::insert(array_map(fn ($r) => ['import_id' => $import->id, 'coordination_hash' => $r[0],
                    'assistance_type' => $r[1], 'assisted_on' => $r[2], 'household_id' => $owners[$r[0]] ?? null], $chunk));
            }
            $import->update(['matched' => $import->rowsList()->whereNotNull('household_id')->distinct()->count('household_id')]);
            Audit::record('coordination.imported', $import, ['partner' => $partner, 'rows' => count($valid), 'rejected' => $rejected, 'matched' => $import->matched]);

            return $import;
        });
    }
}
