<?php

namespace App\Modules\Beneficiaries\Actions;

use App\Models\User;
use App\Modules\Beneficiaries\Http\Requests\HouseholdRequest;
use App\Modules\Beneficiaries\Models\HouseholdImport;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Core\Support\BlindIndex;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bulk registration from a CSV saved from Excel.
 * Step 1 (check): every row goes through exactly the same rules as the registration form;
 * rows that match an existing household (phone or ID) or an earlier row are held back.
 * Step 2 (import): only the valid rows are registered, one by one, through RegisterHousehold.
 */
class ImportHouseholds
{
    public const MAX_ROWS = 1000;

    /** Column => accepted header names (English key, English label, Arabic label). */
    public const COLUMNS = [
        'head_name' => ['اسم رب الأسرة'], 'head_gender' => ['الجنس'], 'head_birth_year' => ['سنة الميلاد'],
        'phone' => ['الهاتف', 'رقم الجوال'], 'national_id' => ['رقم الهوية'],
        'governorate' => ['محافظة السكن الأصلي'], 'district' => ['منطقة السكن الأصلي'], 'address' => ['العنوان'],
        'displacement_status' => ['حالة النزوح'], 'current_governorate' => ['محافظة الإقامة الحالية'],
        'current_locality' => ['منطقة الإقامة الحالية'], 'shelter_type' => ['نوع المأوى'], 'shelter_name' => ['اسم المأوى'],
        'displaced_since' => ['تاريخ النزوح'], 'size' => ['عدد الأفراد'], 'females' => ['الإناث'], 'males' => ['الذكور'],
        'children_under_5' => ['أطفال دون 5'], 'elderly' => ['كبار السن'], 'disabled_members' => ['ذوو الإعاقة'],
        'consent' => ['الموافقة'], 'sms_opt_out' => ['رفض الرسائل'],
    ];

    public function __construct(private RegisterHousehold $register) {}

    public function check(UploadedFile $file, int $officeId, User $user): HouseholdImport
    {
        [$header, $lines] = $this->read($file);
        if (count($lines) > self::MAX_ROWS) {
            throw new BusinessRuleException('import_too_many_rows');
        }
        $map = $this->mapHeader($header);
        if (! isset($map['head_name'], $map['size'])) {
            throw new BusinessRuleException('import_bad_header');
        }

        $values = $this->valueMaps();
        $rows = [];
        $issues = [];
        $seen = [];
        foreach ($lines as $i => $line) {
            $number = $i + 2; // spreadsheet row (header is row 1)
            $raw = [];
            foreach ($map as $column => $index) {
                $raw[$column] = trim((string) ($line[$index] ?? ''));
            }
            if (! array_filter($raw)) {
                continue; // empty line
            }
            $input = $this->translate($raw, $values) + ['office_id' => $officeId];

            try {
                $data = $this->validate($input, $user);
            } catch (ValidationException $e) {
                foreach ($e->errors() as $field => $messages) {
                    $issues[] = ['row' => $number, 'field' => $field, 'message' => $messages[0], 'kind' => 'error'];
                }
                $rows[] = ['row' => $number, 'status' => 'error'];

                continue;
            }

            // Same family twice: already registered, or earlier in this file.
            $keys = array_filter(['p:'.BlindIndex::normalisePhone($data['phone'] ?? null), 'i:'.BlindIndex::normaliseId($data['national_id'] ?? null)], fn ($k) => strlen($k) > 2);
            $existing = $this->register->duplicatesOf($data['phone'] ?? null, $data['national_id'] ?? null);
            $earlier = collect($keys)->map(fn ($k) => $seen[$k] ?? null)->filter()->first();
            if ($existing || $earlier) {
                $issues[] = ['row' => $number, 'field' => $existing ? 'duplicate' : 'duplicate_in_file', 'kind' => 'duplicate',
                    'message' => $existing ? __('import.duplicate_existing', ['refs' => implode(', ', $existing)]) : __('import.duplicate_row', ['row' => $earlier])];
                $rows[] = ['row' => $number, 'status' => 'duplicate'];

                continue;
            }
            foreach ($keys as $k) {
                $seen[$k] = $number;
            }
            $rows[] = ['row' => $number, 'status' => 'valid', 'data' => $data];
        }

        $counts = collect($rows)->countBy('status');
        $import = HouseholdImport::create([
            'office_id' => $officeId, 'user_id' => $user->id, 'filename' => mb_substr($file->getClientOriginalName(), 0, 150),
            'total' => count($rows), 'valid_count' => $counts['valid'] ?? 0, 'error_count' => $counts['error'] ?? 0,
            'duplicate_count' => $counts['duplicate'] ?? 0, 'issues' => $issues, 'payload' => json_encode($rows, JSON_UNESCAPED_UNICODE),
        ]);
        Audit::record('household.import_checked', $import, ['rows' => count($rows), 'valid' => $import->valid_count]);

        return $import;
    }

    public function import(HouseholdImport $import, User $user): HouseholdImport
    {
        if (! $import->isOpen()) {
            throw new BusinessRuleException('import_not_open');
        }
        $imported = 0;
        $skipped = [];
        foreach ($import->rows() as $row) {
            if ($row['status'] !== 'valid') {
                continue;
            }
            try {
                DB::transaction(fn () => $this->register->create($row['data'] + ['consent' => true], $user->id));
                $imported++;
            } catch (BusinessRuleException) {
                $skipped[] = $row['row']; // registered by someone else since the check
            }
        }
        $issues = $import->issues;
        foreach ($skipped as $number) {
            $issues[] = ['row' => $number, 'field' => 'duplicate', 'kind' => 'duplicate', 'message' => __('errors.possible_duplicate')];
        }
        $import->update(['status' => 'imported', 'imported_count' => $imported, 'issues' => $issues, 'payload' => null, 'finished_at' => now()]);
        Audit::record('household.import_completed', $import, ['imported' => $imported, 'skipped' => count($skipped)]);

        return $import;
    }

    public function discard(HouseholdImport $import): void
    {
        $import->update(['status' => 'discarded', 'payload' => null, 'finished_at' => now()]);
        Audit::record('household.import_discarded', $import);
    }

    /** Template: header row (Arabic labels) and one fictional example. */
    public static function template(): array
    {
        $header = array_map(fn ($names) => $names[0], self::COLUMNS);
        $example = ['أم محمد الخيالية', 'أنثى', '1985', '0599000000', '', 'رفح', 'تل السلطان', '', 'نازح', 'خان يونس', 'المواصي',
            'خيمة / مخيم', 'مخيم تجريبي 1', '2024-05-10', '6', '4', '2', '2', '0', '0', 'نعم', 'لا'];

        return [$header, $example];
    }

    private function validate(array $input, User $user): array
    {
        $request = HouseholdRequest::create('/households', 'POST', $input);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $user);
        $request->setRouteResolver(fn () => null);
        $request->validateResolved();

        return $request->validated();
    }

    /** Reads the CSV (comma or semicolon, UTF-8 with or without BOM, or Arabic Windows encoding). */
    private function read(UploadedFile $file): array
    {
        $content = file_get_contents($file->getRealPath());
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = @iconv('CP1256', 'UTF-8//IGNORE', $content) ?: $content;
        }
        $lines = preg_split('/\r\n|\n|\r/', trim($content));
        $delimiter = substr_count($lines[0] ?? '', ';') > substr_count($lines[0] ?? '', ',') ? ';' : ',';
        $rows = array_map(fn ($l) => str_getcsv($l, $delimiter), $lines);
        $header = array_shift($rows) ?? [];

        return [$header, $rows];
    }

    private function mapHeader(array $header): array
    {
        $map = [];
        foreach ($header as $index => $name) {
            $name = trim(mb_strtolower((string) $name));
            foreach (self::COLUMNS as $column => $labels) {
                if ($name === $column || in_array($name, array_map('mb_strtolower', $labels), true) || $name === mb_strtolower(__('import.col.'.$column, [], 'en'))) {
                    $map[$column] = $index;
                }
            }
        }

        return $map;
    }

    /** Lookup tables: Arabic or English label => stored key. */
    private function valueMaps(): array
    {
        $label = fn (string $key) => array_unique([mb_strtolower($key), mb_strtolower(__($key, [], 'en')), __($key, [], 'ar')]);
        $maps = ['governorate' => [], 'locality' => [], 'shelter' => []];
        foreach (config('aid.governorates') as $g => $localities) {
            foreach ($label("governorate.{$g}") as $l) {
                $maps['governorate'][$l] = $g;
            }
            $maps['governorate'][$g] = $g;
            foreach ($localities as $loc) {
                foreach ($label("locality.{$loc}") as $l) {
                    $maps['locality'][$l] = $loc;
                }
                $maps['locality'][$loc] = $loc;
            }
        }
        foreach (config('aid.shelter_types') as $s) {
            foreach ($label("shelter.{$s}") as $l) {
                $maps['shelter'][$l] = $s;
            }
            $maps['shelter'][$s] = $s;
        }

        return $maps;
    }

    private function translate(array $raw, array $maps): array
    {
        $key = fn (array $map, string $v) => $v === '' ? null : ($map[mb_strtolower($v)] ?? $map[$v] ?? $v);
        $yes = fn (string $v) => in_array(mb_strtolower($v), ['1', 'yes', 'y', 'true', 'نعم', 'موافق'], true);
        $out = $raw;
        $out['head_gender'] = match (mb_strtolower($raw['head_gender'] ?? '')) {
            'f', 'female', 'أنثى', 'انثى' => 'f', 'm', 'male', 'ذكر' => 'm', default => $raw['head_gender'] ?? null,
        };
        $out['displacement_status'] = match (mb_strtolower($raw['displacement_status'] ?? '')) {
            'displaced', 'نازح', 'نازحة', 'نعم' => 'displaced', 'resident', 'غير نازح', 'مقيم', 'لا', '' => 'resident', default => $raw['displacement_status'],
        };
        foreach (['governorate', 'current_governorate'] as $f) {
            $out[$f] = $key($maps['governorate'], $raw[$f] ?? '');
        }
        foreach (['district', 'current_locality'] as $f) {
            $out[$f] = $key($maps['locality'], $raw[$f] ?? '');
        }
        $out['shelter_type'] = $key($maps['shelter'], $raw['shelter_type'] ?? '');
        $out['consent'] = $yes($raw['consent'] ?? '');
        $out['sms_opt_out'] = $yes($raw['sms_opt_out'] ?? '');

        return array_map(fn ($v) => $v === '' ? null : $v, $out);
    }
}
