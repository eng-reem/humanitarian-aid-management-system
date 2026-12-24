<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Beneficiaries\Actions\ManageEnrolment;
use App\Modules\Beneficiaries\Actions\RegisterHousehold;
use App\Modules\DataQuality\Actions\DetectDuplicates;
use App\Modules\DataQuality\Actions\ReviewDuplicate;
use App\Modules\DataQuality\Models\DuplicateCandidate;
use App\Modules\Distributions\Actions\GenerateRecipientList;
use App\Modules\Distributions\Actions\RecordReceipt;
use App\Modules\Distributions\Actions\SaveDistribution;
use App\Modules\Distributions\Actions\TransitionDistribution;
use App\Modules\Feedback\Actions\ManageFeedbackCase;
use App\Modules\Feedback\Actions\RegisterFeedbackCase;
use App\Modules\Inventory\Actions\StockLedger;
use App\Modules\Inventory\Models\InventoryItem;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Messaging\Actions\NotifyRecipients;
use App\Modules\Monitoring\Actions\ManageSurvey;
use App\Modules\Organisation\Models\Office;
use App\Modules\Programmes\Actions\SaveProject;
use App\Modules\Programmes\Actions\TransitionProject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Synthetic demo data for operations in the Gaza Strip.
 * Every person, phone number, ID number, donor and project is FICTIONAL.
 * Governorates and localities are real. Data is created through the modules'
 * Actions, so it follows the same rules as data entered by users, and a fixed
 * seed makes every run identical.
 *
 * Demo password for every account: "password".
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Field offices serve the governorates where people live NOW (north → south).
     * Rafah is inaccessible, so it has no office: its people are registered where they are displaced.
     */
    private const FIELD_OFFICES = [
        ['FO-NGZ', 'north_gaza', 'North Gaza Field Office', 'مكتب شمال غزة الميداني', 'north'],
        ['FO-GZC', 'gaza', 'Gaza City Field Office', 'مكتب مدينة غزة الميداني', 'gaza'],
        ['FO-MID', 'middle_area', 'Middle Area Field Office', 'مكتب المحافظة الوسطى الميداني', 'middle'],
        ['FO-KHY', 'khan_younis', 'Khan Younis Field Office', 'مكتب خان يونس الميداني', 'khanyounis'],
    ];

    /** Where households come from (weights): many from Rafah and the north. */
    private const ORIGIN_WEIGHTS = ['north_gaza' => 24, 'gaza' => 24, 'middle_area' => 12, 'khan_younis' => 18, 'rafah' => 22];

    /** Where displaced households are now (weights): mostly the south coast and the Middle Area. */
    private const CURRENT_WEIGHTS = ['north_gaza' => 4, 'gaza' => 18, 'middle_area' => 36, 'khan_younis' => 42];

    private const DISPLACED_SHELTERS = ['tent_camp' => 46, 'collective_centre' => 24, 'host_family' => 15, 'rented' => 8, 'damaged_home' => 3, 'other' => 4];

    private const FIRST_F = ['أمل', 'هدى', 'مريم', 'فاطمة', 'نور', 'رنا', 'سلمى', 'ليلى', 'حنان', 'سميرة', 'زينب', 'عائشة', 'ريم', 'داليا', 'وفاء', 'آمنة', 'إسراء', 'سماح'];

    private const FIRST_M = ['أحمد', 'خالد', 'عمر', 'يوسف', 'حسن', 'علي', 'محمود', 'سامي', 'فادي', 'طارق', 'إبراهيم', 'نبيل', 'وليد', 'ماجد', 'رامي', 'محمد', 'عبد الله', 'إياد'];

    private const FAMILY = ['المصري', 'النجار', 'أبو عودة', 'حمد', 'الأغا', 'شاهين', 'أبو جراد', 'الأسطل', 'برباخ', 'قديح', 'الفرا', 'الحلو', 'عاشور', 'أبو رمضان', 'السقا', 'الشوا', 'عياد', 'أبو سمرة'];

    /** [sector, name, donor, modality, items per household, cash amount ₪, round every N months, decided by] */
    private const PROJECTS = [
        ['food_security', 'Emergency Food Parcels for Displaced Families', 'Fictional Food Relief Fund', 'food_parcel', 1, null, 1, 'pm.food'],
        ['wash', 'Hygiene Kits and WASH Support', 'Fictional WASH Consortium', 'hygiene_kit', 1, null, 2, 'pm.food'],
        ['cash', 'Multi-Purpose Cash Assistance', 'Fictional Cash Facility', 'cash', null, 750, 1, 'pm.cash'],
        ['shelter', 'Winterisation and Shelter Kits', 'Fictional Shelter Trust', null, null, null, null, 'pm.food'],
    ];

    /** Fictional donors: [name, type, country, active]. */
    private const DONORS = [
        'food' => ['Fictional Food Relief Fund', 'foundation', null, true],
        'wash' => ['Fictional WASH Consortium', 'multilateral', null, true],
        'cash' => ['Fictional Cash Facility', 'multilateral', null, true],
        'shelter' => ['Fictional Shelter Trust', 'foundation', null, true],
        'northland' => ['Northland Development Agency (fictional)', 'government', 'Northland (fictional)', true],
        'pooled' => ['Eastbridge Humanitarian Pooled Fund (fictional)', 'multilateral', null, true],
        'cedar' => ['Cedar Family Foundation (fictional)', 'foundation', 'Cedaria (fictional)', true],
        'harbour' => ['Harbour Retail Group (fictional)', 'private', null, false],
    ];

    /**
     * Fictional grants: [donor, reference, title, currency, shekels per unit, amount, months from start to end,
     * status, [project index => share of that project's budget]]. Project index as in PROJECTS.
     */
    private const GRANTS = [
        ['food', 'FFRF-2025-014', 'Emergency food assistance for displaced families', 'USD', 3.65, 650000, 22, 'active', [0 => 0.55]],
        ['northland', 'NDA/HUM/25/88', 'Basic needs and WASH in the southern governorates', 'EUR', 3.95, 900000, 24, 'active', [0 => 0.3, 1 => 0.6]],
        ['wash', 'WASHC-GZ-031', 'Hygiene kits and water point repair', 'USD', 3.65, 260000, 20, 'active', [1 => 0.35]],
        ['cash', 'FCF-MPCA-2025-07', 'Multi-purpose cash for crisis-affected households', 'ILS', 1, 2400000, 21, 'active', [2 => 0.5]],
        ['pooled', 'EHPF-PS-25-0412', 'Pooled fund allocation: cash and food security', 'USD', 3.65, 520000, 18, 'active', [2 => 0.4, 0 => 0.1]],
        ['shelter', 'FST-WIN-2026', 'Winterisation kits for families in shelters', 'GBP', 4.6, 180000, 12, 'pipeline', [3 => 0.7]],
        ['cedar', 'CFF-0093', 'Unearmarked contribution', 'CHF', 4.1, 90000, 24, 'active', []],
        ['harbour', 'HRG-CSR-24', 'In-kind and cash donation, 2024 winter', 'ILS', 1, 150000, 6, 'closed', []],
    ];

    /** @var array<string, \App\Modules\Programmes\Models\Grant> */
    private array $grants = [];

    private ?User $grantsOfficer = null;

    private Carbon $realNow;

    private Carbon $base;

    public function run(): void
    {
        $this->realNow = now()->copy();
        $this->base = now()->subMonths(13)->startOfMonth()->setTime(9, 0);
        mt_srand(2026);
        // Demo messages are "sent" straight away through the log gateway (no queue worker needed).
        config(['queue.default' => 'sync']);
        fake()->seed(2026);
        Carbon::setTestNow($this->base);

        // One transaction: much faster on SQLite, and all-or-nothing.
        DB::transaction(fn () => $this->build());

        Carbon::setTestNow();
    }

    private array $warehouses = [];

    private array $keepers = [];

    private int $grn = 0;

    private function build(): void
    {
        $hq = Office::create(['code' => 'HQ', 'type' => 'hq', 'name_en' => 'GRI Headquarters', 'name_ar' => 'المقر الرئيسي']);
        $co = Office::create(['parent_id' => $hq->id, 'code' => 'CO-GZ', 'type' => 'country', 'country_code' => 'PS',
            'name_en' => 'Gaza Country Office', 'name_ar' => 'مكتب غزة']);

        $admin = $this->user('System Admin', 'admin@gri.example', $hq, 'system_admin');
        $this->user('Global Viewer', 'viewer@gri.example', $hq, 'viewer');
        $director = $this->user('Country Director', 'director@gri.example', $co, 'country_director');
        $managers = [
            'pm.food' => $this->user('Project Manager (Food & WASH)', 'pm.food@gri.example', $co, 'project_manager'),
            'pm.cash' => $this->user('Project Manager (Cash)', 'pm.cash@gri.example', $co, 'project_manager'),
        ];
        $cfm = $this->user('CFM Officer', 'cfm@gri.example', $co, 'cfm_officer');
        $psea = $this->user('PSEA Focal Point', 'psea@gri.example', $co, 'cfm_focal_point_restricted');
        $this->grantsOfficer = $this->user('Grants Officer', 'grants.hq@gri.example', $hq, 'grants_officer');
        Auth::setUser($admin);
        $this->donorsAndGrants($co);

        $fieldOffices = [];
        foreach (self::FIELD_OFFICES as [$code, $governorate, $en, $ar, $login]) {
            $fo = Office::create(['parent_id' => $co->id, 'code' => $code, 'type' => 'field', 'country_code' => 'PS', 'name_en' => $en, 'name_ar' => $ar]);
            $officer = $this->user("Field Officer {$en}", "field.{$login}@gri.example", $fo, 'field_officer');
            $fieldOffices[$governorate] = ['fo' => $fo, 'officer' => $officer, 'governorate' => $governorate];
        }
        $this->setUpWarehouses($fieldOffices);

        $households = $this->registerHouseholds($fieldOffices);
        $this->memberChanges($households);

        $start = $this->base->copy()->addDays(40); // projects start after the registration campaign
        foreach (self::PROJECTS as $index => $definition) {
            $this->runProject($index, $definition, $start, $co, $director, $managers, $fieldOffices, $households);
        }

        $this->grantReports();
        $this->feedback($co, $cfm, $psea, $fieldOffices, $households);
        $this->followUpCalls();
        $this->targets();
        $this->partnerList();
        // Two households asked for their data to be erased (fictional).
        Carbon::setTestNow($this->realNow->copy()->subDays(9));
        $pm = User::role('project_manager')->first();
        \App\Modules\Beneficiaries\Models\Household::where('status', 'active')->whereHas('receipts', fn ($r) => $r->where('status', 'received'))->inRandomOrder()->limit(2)->get()
            ->each(fn ($h, $k) => app(\App\Modules\DataQuality\Actions\AnonymiseHousehold::class)->handle($h, 'consent_withdrawn', $pm->id, $k ? 'phone' : 'in_person'));
        Carbon::setTestNow($this->realNow);

        // A damaged batch leaves one warehouse low on hygiene kits (shows the low-stock alert).
        Carbon::setTestNow($this->realNow->copy()->subDays(2));
        $kits = InventoryItem::forModality('hygiene_kit');
        $kh = $this->warehouses['khan_younis'];
        if (($balance = $kh->balanceOf($kits->id)) > 60) {
            Auth::setUser($this->keepers['khan_younis']);
            app(StockLedger::class)->writeOff($kh, $kits, 'loss', $balance - 60, 'غرق جزء من المخزن بعد المنخفض الجوي (بيانات تجريبية)', $this->keepers['khan_younis']);
        }

        // 7. Morning alerts for staff (overdue cases, decisions waiting, codes expiring).
        Carbon::setTestNow($this->realNow);
        \Illuminate\Support\Facades\Artisan::call('aid:daily-alerts');

        // 6. Duplicate check, with some cases already reviewed by a project manager.
        Carbon::setTestNow($this->realNow->copy()->subDays(3));
        Auth::setUser($admin);
        app(DetectDuplicates::class)->run();
        $pm = $managers['pm.food'];
        Auth::setUser($pm);
        foreach (DuplicateCandidate::orderByDesc('score')->get() as $i => $candidate) {
            if ($i % 4 === 0 && in_array('national_id', $candidate->reasons, true)) {
                app(ReviewDuplicate::class)->confirm($candidate, $candidate->householdA, $pm, 'Same family re-registered after displacement');
            } elseif ($i % 4 === 1 && $candidate->reasons === ['name']) {
                app(ReviewDuplicate::class)->notDuplicate($candidate, $pm, 'Different families with similar names');
            }
        }
    }

    /** 1. Registration campaign: each household is registered by the office where it lives now. */
    private function registerHouseholds(array $fieldOffices): array
    {
        $households = [];
        $phones = [];
        $inaccessible = config('aid.inaccessible_governorates');
        for ($i = 0; $i < 360; $i++) {
            $origin = $this->pick(self::ORIGIN_WEIGHTS);
            $displaced = in_array($origin, $inaccessible, true) || mt_rand(1, 100) <= 78;
            $current = $displaced ? $this->pick(self::CURRENT_WEIGHTS) : $origin;
            ['fo' => $fo, 'officer' => $officer] = $fieldOffices[$current];
            Auth::setUser($officer);

            $female = mt_rand(1, 100) <= 40;
            $size = mt_rand(2, 12);
            $females = mt_rand(1, $size - 1);
            $data = [
                'office_id' => $fo->id,
                'head_name' => ($female ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)]).' '.self::FIRST_M[mt_rand(0, 17)].' '.self::FAMILY[mt_rand(0, 17)],
                'head_gender' => $female ? 'f' : 'm',
                'head_birth_year' => mt_rand(now()->year - 78, now()->year - 19),
                'phone' => '+970'.(mt_rand(0, 1) ? '59' : '56').mt_rand(1000000, 9999999),
                'national_id' => (string) mt_rand(400000000, 999999999),
                'governorate' => $origin,
                'district' => $this->locality($origin),
                'size' => $size,
                'females' => $females,
                'males' => $size - $females,
                'children_under_5' => mt_rand(0, min(4, $size - 1)),
                'elderly' => mt_rand(0, 100) < 30 ? mt_rand(1, 2) : 0,
                'disabled_members' => mt_rand(0, 100) < 18 ? 1 : 0,
                'consent' => true,
            ];
            // Most families are registered member by member; about 12% with counts only (rapid registration),
            // to be completed later (a data-quality item).
            if (mt_rand(1, 100) <= 88) {
                $data['members'] = $this->family($data, $size);
                unset($data['size'], $data['females'], $data['males'], $data['children_under_5'], $data['elderly'], $data['disabled_members']);
            }
            if ($displaced) {
                // Al-Mawasi (Khan Younis) hosts most of the tent camps.
                $locality = $current === 'khan_younis' && mt_rand(1, 100) <= 60 ? 'al_mawasi' : $this->locality($current);
                $shelter = $locality === 'al_mawasi' && mt_rand(1, 100) <= 80 ? 'tent_camp' : $this->pick(self::DISPLACED_SHELTERS);
                $data += [
                    'displacement_status' => 'displaced',
                    'current_governorate' => $current,
                    'current_locality' => $locality,
                    'shelter_type' => $shelter,
                    'shelter_name' => match ($shelter) {
                        'collective_centre' => 'مركز إيواء مدرسة رقم '.mt_rand(1, 60),
                        'tent_camp' => 'مخيم '.self::FAMILY[mt_rand(0, 17)].' — قطاع '.mt_rand(1, 30),
                        default => null,
                    },
                    'displaced_since' => $this->base->copy()->subDays(mt_rand(30, 420))->toDateString(),
                ];
            } else {
                $data += [
                    'displacement_status' => 'resident',
                    'shelter_type' => mt_rand(1, 100) <= 55 ? 'damaged_home' : 'own_home',
                    'address' => 'Street '.mt_rand(1, 90).', building '.mt_rand(1, 60),
                ];
            }
            // About 3% are re-registrations with a phone already on file (data-quality case).
            if ($phones && mt_rand(1, 100) <= 3) {
                $data['phone'] = $phones[array_rand($phones)];
                $data['confirm_not_duplicate'] = true;
            }
            // A few records are incomplete (data-quality cases): no phone, or displaced without shelter type.
            if (mt_rand(1, 100) <= 4) {
                unset($data['phone']);
            }
            if ($displaced && mt_rand(1, 100) <= 3) {
                $data['shelter_type'] = null;
            }
            $phones[] = $data['phone'] ?? null;
            $households[] = [app(RegisterHousehold::class)->create($data, $officer->id), $officer, $data];
            Carbon::setTestNow(now()->addMinutes(mt_rand(15, 120)));
        }

        // Displaced families registered AGAIN where they moved, with the name spelled differently
        // and the same ID number (the duplicate check should find them).
        for ($i = 0; $i < 12; $i++) {
            [, , $original] = $households[mt_rand(0, count($households) - 1)];
            $others = array_values(array_diff(array_keys($fieldOffices), [$original['current_governorate'] ?? $original['governorate']]));
            $where = $others[mt_rand(0, count($others) - 1)];
            ['fo' => $fo, 'officer' => $officer] = $fieldOffices[$where];
            Auth::setUser($officer);
            $data = array_merge($original, [
                'office_id' => $fo->id,
                'head_name' => strtr($original['head_name'], ['أ' => 'ا', 'إ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'عبد الله' => 'عبدالله', 'أبو ' => 'ابو ']),
                'phone' => '+970'.(mt_rand(0, 1) ? '59' : '56').mt_rand(1000000, 9999999),  // new SIM after displacement
                'national_id' => $i % 3 === 2 ? null : $original['national_id'],          // sometimes the ID is not given
                'displacement_status' => 'displaced', 'current_governorate' => $where, 'current_locality' => $this->locality($where),
                'shelter_type' => 'tent_camp', 'confirm_not_duplicate' => true,
            ]);
            $households[] = [app(RegisterHousehold::class)->create($data, $officer->id), $officer, $data];
            Carbon::setTestNow(now()->addMinutes(mt_rand(15, 120)));
        }

        return $households;
    }

    private function locality(string $governorate): string
    {
        $localities = config("aid.governorates.{$governorate}");

        return $localities[mt_rand(0, count($localities) - 1)];
    }

    /** Weighted random pick from [value => weight]. */
    /**
     * A plausible family for a head of household: spouse, children, sometimes a grandparent or another relative.
     * Fictional names built from the demo name lists. Everyone except the head ($size - 1 people).
     */
    private function family(array $head, int $size): array
    {
        $year = now()->year;
        // Names are "first father family"; "عبد الله" is one first name in two words.
        $words = explode(' ', $head['head_name']);
        $first = $words[0] === 'عبد' ? 2 : 1;
        $headFirst = implode(' ', array_slice($words, 0, $first));
        $father = ($words[$first] ?? '') === 'عبد' ? 2 : 1;
        $surname = implode(' ', array_slice($words, $first + $father)) ?: self::FAMILY[0];
        $used = [$headFirst => true];   // children are not given the head's own first name
        $headAge = $year - $head['head_birth_year'];
        $people = [];
        $youngestParent = $head['head_birth_year'];
        $firstName = function (string $sex) use (&$used): string {
            do {   // no two children of a family with the same first name
                $name = $sex === 'f' ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)];
            } while (isset($used[$name]) && count($used) < 30);
            $used[$name] = true;

            return $name;
        };
        $person = fn (string $sex, int $birthYear, string $relationship, ?string $name = null) => [
            'full_name' => $name ?? $firstName($sex).' '.$headFirst.' '.$surname,
            'sex' => $sex, 'birth_year' => $birthYear, 'relationship' => $relationship,
            'disability' => mt_rand(1, 100) <= 6,
            'chronic_illness' => $year - $birthYear >= 45 && mt_rand(1, 100) <= 30,
            'pregnant_or_lactating' => false,
        ];
        // Spouse: most male heads are married; many female heads are widowed or alone.
        if ($size > 1 && ($head['head_gender'] === 'm' ? mt_rand(1, 100) <= 92 : mt_rand(1, 100) <= 25)) {
            $sex = $head['head_gender'] === 'm' ? 'f' : 'm';
            $spouse = $person($sex, min($year - 18, $head['head_birth_year'] + mt_rand(-3, 8)), 'spouse',
                ($sex === 'f' ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)]).' '.self::FIRST_M[mt_rand(0, 17)].' '.self::FAMILY[mt_rand(0, 17)]);
            $youngestParent = max($youngestParent, $spouse['birth_year']);
            $spouse['pregnant_or_lactating'] = $sex === 'f' && $year - $spouse['birth_year'] <= 42 && mt_rand(1, 100) <= 20;
            $people[] = $spouse;
        }
        // An elderly parent lives with one family in five.
        if (count($people) < $size - 1 && $headAge < 60 && mt_rand(1, 100) <= 20) {
            $sex = mt_rand(0, 1) ? 'f' : 'm';
            $people[] = $person($sex, $head['head_birth_year'] - mt_rand(20, 30), 'parent', ($sex === 'f' ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)]).' '.self::FIRST_M[mt_rand(0, 17)].' '.$surname);
        }
        // Children born while the head was 20 to 45; for older heads the young ones are grandchildren.
        $from = $youngestParent + 20;   // both parents at least 20 at the first birth
        $to = min($head['head_birth_year'] + 45, $year);
        while (count($people) < $size - 1) {
            $grand = $headAge >= 50 && ($to < $year - 10 || mt_rand(1, 100) <= 45);
            $born = $grand ? mt_rand(max($from + 20, $year - 15), $year) : mt_rand(min($from, $year), max(min($from, $year), $to));
            $people[] = $person(mt_rand(0, 1) ? 'f' : 'm', $born, $grand ? 'grandchild' : (mt_rand(1, 100) <= 95 ? 'child' : 'other_relative'));
        }

        return $people;
    }

    /** Life goes on after registration: births, people leaving, a new head after a death. */
    private function memberChanges(array $households): void
    {
        $members = app(\App\Modules\Beneficiaries\Actions\ManageMembers::class);
        $withList = array_values(array_filter($households, fn ($h) => $h[0]->members_recorded));
        Carbon::setTestNow($this->base->copy()->addDays(25));
        foreach (array_slice($withList, 0, 40) as $i => [$household, $officer]) {
            Auth::setUser($officer);
            $household->refresh();
            $others = $household->members()->active()->where('is_head', false)->get();
            if ($i % 4 === 0) {
                // A birth: the head's child if the head is young enough, otherwise a grandchild.
                $existing = $household->members()->pluck('full_name')->all();
                $sex = mt_rand(0, 1) ? 'f' : 'm';
                $young = now()->year - $household->head_birth_year <= 45;
                $parent = $young ? $household->members()->where('is_head', true)->value('full_name') : ($others->where('relationship', 'child')->where('sex', 'm')->sortBy('birth_year')->first()?->full_name ?? $household->head_name);
                $words = explode(' ', $parent);
                $given = $words[0] === 'عبد' ? $words[0].' '.$words[1] : $words[0];
                do {
                    $name = ($sex === 'f' ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)]).' '.$given.' '.end($words);
                } while (in_array($name, $existing, true));
                $members->add($household, ['full_name' => $name, 'sex' => $sex, 'birth_year' => now()->year, 'relationship' => $young ? 'child' : 'grandchild'], $officer->id);
            } elseif ($i % 4 === 1 && ($leaving = $others->where('relationship', 'child')->sortBy('birth_year')->first())) {
                // The eldest child leaves (marriage, a move, or separated by displacement).
                $members->leave($household, $leaving, ['moved_out', 'married', 'separated'][mt_rand(0, 2)], now()->subDays(mt_rand(1, 20))->toDateString(), $officer->id);
            } elseif ($i % 13 === 2 && ($adult = $others->first(fn ($m) => $m->age() >= 18 && $m->relationship !== 'parent'))) {
                // The head died; an adult member takes over and the former head is recorded as having left.
                $former = $household->members()->where('is_head', true)->first();
                $members->makeHead($household, $adult, $adult->relationship === 'spouse' ? 'spouse' : 'parent', $officer->id);
                $members->leave($household->refresh(), $former->refresh(), 'deceased', now()->subDays(mt_rand(1, 20))->toDateString(), $officer->id);
            }
            Carbon::setTestNow(now()->addHours(mt_rand(2, 30)));
        }
    }

    private function pick(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $value => $weight) {
            if (($roll -= $weight) <= 0) {
                return $value;
            }
        }

        return array_key_first($weights);
    }

    /** 2–4. Project lifecycle, two-step eligibility, and distribution rounds. */
    private function runProject(int $index, array $definition, Carbon $start, Office $co, User $director, array $managers, array $fieldOffices, array $households): void
    {
        [$sector, $name, $donor, $modality, $items, $cash, $every, $managerKey] = $definition;
        $pm = $managers[$managerKey];
        $officerByOffice = collect($fieldOffices)->mapWithKeys(fn ($f) => [$f['fo']->id => $f['officer']]);

        Carbon::setTestNow($start->copy()->addDays($index));
        Auth::setUser($pm);
        $project = app(SaveProject::class)->create([
            'name' => $name, 'office_id' => $co->id, 'sector' => $sector, 'donor_name' => $donor,
            'start_date' => now()->toDateString(), 'end_date' => now()->addMonths(18)->toDateString(),
            'budget' => mt_rand(8, 40) * 100000,
            'description' => 'Fictional '.str_replace('_', ' ', $sector).' project in the Gaza Strip, for demonstration only.',
        ], $pm->id);
        $this->fund($project, $index);
        if ($modality === null) {
            return; // stays in the pipeline
        }
        Auth::setUser($director);
        app(TransitionProject::class)->handle($project, 'approve', $director);
        app(TransitionProject::class)->handle($project, 'activate', $director);

        // Field officer verifies, project manager decides (two different people).
        foreach ($households as [$household, $officer]) {
            if (mt_rand(1, 100) > ($modality === 'cash' ? 45 : 65)) {
                continue;
            }
            $enrolment = app(ManageEnrolment::class)->enrol($project, $household);
            if (mt_rand(1, 100) <= 8) {
                continue; // still waiting for verification
            }
            app(ManageEnrolment::class)->verify($enrolment, $officer, mt_rand(1, 100) > 4);
            if ($enrolment->status->value !== 'verified' || mt_rand(1, 100) <= 6) {
                continue; // not verified, or awaiting a decision
            }
            $eligible = $household->vulnerability_score >= 15 || mt_rand(1, 100) > 30;
            app(ManageEnrolment::class)->decide($enrolment, $pm, $eligible, $eligible ? null : 'Below the vulnerability threshold');
        }

        for ($r = 1; $r <= 20; $r++) {
            $date = $start->copy()->addMonths($r * $every)->addDays(5 + $index);
            if ($date->gt($this->realNow->copy()->addDays(25))) {
                break;
            }
            Carbon::setTestNow($date->copy()->setTime(8, 0));
            Auth::setUser($pm);
            $sites = array_keys($fieldOffices);
            $site = $sites[$r % count($sites)];
            $distribution = app(SaveDistribution::class)->create($project->fresh('office'), [
                'title' => __('modality.'.$modality, [], 'ar').' — الجولة '.$r,
                'modality' => $modality,
                'planned_date' => $date->toDateString(),
                'location' => 'نقطة توزيع '.__('locality.'.config("aid.governorates.{$site}")[0], [], 'ar'),
                'items_per_household' => $items,
                'cash_amount' => $cash,
                'codes_expire_at' => $modality === 'cash' ? $date->copy()->addDays(14)->toDateString() : null,
                'target_governorate' => $site,
            ], $pm->id);
            app(GenerateRecipientList::class)->handle($distribution);
            // SMS the day before: date and place to everyone, and the redemption code for cash.
            // (Only for rounds whose "day before" has already come.)
            if ($date->copy()->subDay()->lte($this->realNow)) {
                Carbon::setTestNow($date->copy()->subDay()->setTime(10, 0));
                app(NotifyRecipients::class)->bulk($distribution, 'notice', $pm);
                if ($modality === 'cash') {
                    app(NotifyRecipients::class)->bulk($distribution, 'code', $pm);
                }
            }
            Carbon::setTestNow($date->copy()->setTime(8, 0));

            if ($date->gt($this->realNow)) {
                break; // next round: list ready, distribution still "planned"
            }
            $this->supply($distribution, $site, $date);
            Carbon::setTestNow($date->copy()->setTime(8, 0));
            Auth::setUser($pm);
            app(TransitionDistribution::class)->handle($distribution, 'start');
            $isLast = $date->gt($this->realNow->copy()->subDays(28 * $every));
            $show = $isLast ? 60 : mt_rand(85, 97);

            foreach ($distribution->recipients()->with(['distribution', 'household'])->get() as $recipient) {
                if (mt_rand(1, 100) > $show) {
                    continue;
                }
                Carbon::setTestNow(now()->addMinutes(mt_rand(1, 3)));
                $officer = $officerByOffice[$recipient->household->office_id];
                Auth::setUser($officer);
                $proxy = mt_rand(1, 100) <= 8 ? self::FIRST_F[mt_rand(0, 17)].' '.self::FAMILY[mt_rand(0, 17)] : null;
                if ($modality === 'cash') {
                    app(RecordReceipt::class)->byCode($distribution, $recipient->redemption_code, $officer->id, 'code', $proxy);
                } else {
                    app(RecordReceipt::class)->forRecipient($recipient, $officer->id, 'web', $proxy);
                }
            }
            if (! $isLast) {
                Auth::setUser($pm);
                app(TransitionDistribution::class)->handle($distribution, 'close');
            }
        }
    }

    /**
     * What each project promised its donor. Set from its real pace so the demo shows a mix:
     * some projects on track, one behind. Percentages are typical quality bars.
     */
    private function targets(): void
    {
        $factors = [0.95, 1.6, 1.15, 1.05];
        foreach (\App\Modules\Programmes\Models\Project::where('status', 'active')->orderBy('id')->get() as $i => $project) {
            $elapsed = max(5, \App\Modules\Programmes\Queries\ProjectIndicators::elapsedShare($project)) / 100;
            $hh = DB::table('distribution_recipients as r')->join('distributions as d', 'd.id', '=', 'r.distribution_id')
                ->where('d.project_id', $project->id)->where('r.status', 'received');
            $reached = (clone $hh)->distinct()->count('r.household_id');
            $people = DB::table('households')->whereIn('id', (clone $hh)->select('r.household_id'))->sum('size');
            $items = (clone $hh)->selectRaw('d.modality, sum(r.quantity) as q, sum(r.amount) as a')->groupBy('d.modality')->get()->keyBy('modality');
            $f = $factors[$i % count($factors)];
            $round = fn ($v, $to) => max($to, (int) (ceil($v / $to) * $to));
            $set = [
                // Households are reached early and again in later rounds, so the target is close to today's reach.
                'households_reached' => $round($reached * $f * 1.1, 10),
                'individuals_reached' => $round($people * $f * 1.1, 50),
                'received_full_rate' => 90, 'satisfied_rate' => 75, 'complaints_on_time_rate' => 85,
            ];
            foreach (['food_parcel' => 'food_parcels_delivered', 'hygiene_kit' => 'hygiene_kits_delivered'] as $m => $key) {
                if (isset($items[$m])) {
                    $set[$key] = $round($items[$m]->q / $elapsed * $f * 0.9, 50);
                }
            }
            if (isset($items['cash'])) {
                $set['cash_disbursed'] = $round($items['cash']->a / $elapsed * $f * 0.9, 1000);
            }
            foreach ($set as $indicator => $target) {
                $project->targets()->create(['indicator' => $indicator, 'target' => $target]);
            }
        }
    }

    /** A fictional partner agency shared its list: some of our households, some people we do not know. */
    private function partnerList(): void
    {
        $hashes = \App\Modules\Beneficiaries\Models\Household::where('status', 'active')->whereNotNull('coordination_hash')
            ->inRandomOrder()->limit(40)->pluck('coordination_hash');
        $lines = ['id_hash,assistance_type,assisted_on'];
        foreach ($hashes as $hash) {
            $lines[] = $hash.','.['food', 'food', 'cash', 'hygiene'][mt_rand(0, 3)].','.$this->realNow->copy()->subDays(mt_rand(3, 75))->toDateString();
        }
        for ($i = 0; $i < 25; $i++) {
            $lines[] = hash('sha256', 'unknown-'.$i).',food,'.$this->realNow->copy()->subDays(mt_rand(3, 75))->toDateString();
        }
        $path = tempnam(sys_get_temp_dir(), 'partner');
        file_put_contents($path, implode("\n", $lines)."\n");
        Carbon::setTestNow($this->realNow->copy()->subDays(2));
        app(\App\Modules\Coordination\Actions\ExchangeLists::class)->import($path, 'مؤسسة شريكة (تجريبية)', User::role('project_manager')->first());
        Carbon::setTestNow($this->realNow);
        unlink($path);
    }

    /** Post-distribution monitoring: a sample of each finished round is called back a few days later. */
    private function followUpCalls(): void
    {
        $officers = User::role('field_officer')->get()->keyBy('office_id');
        $comments = ['الطرد كان ناقصاً من الزيت هذه المرة.', 'شكراً لكم، وصلنا الطرد كاملاً.', 'الطابور كان طويلاً جداً تحت الشمس.',
            'نتمنى أن يكون التوزيع أقرب للمخيم.', 'وصلتنا الرسالة قبل يوم وكان ذلك مفيداً.', 'نحتاج إلى حليب أطفال إضافة للطرد.',
            'المبلغ ساعدنا في شراء الدواء.', 'التنظيم أفضل من المرة السابقة.'];
        $fraudBudget = 2;
        foreach (\App\Modules\Distributions\Models\Distribution::whereIn('status', ['closed', 'in_progress'])->orderBy('planned_date')->get() as $distribution) {
            $start = $distribution->planned_date->copy()->addDays(3)->setTime(9, 0);
            if ($start->gt($this->realNow)) {
                continue;
            }
            Carbon::setTestNow($start);
            $pm = User::find($distribution->created_by);
            Auth::setUser($pm);
            $survey = app(ManageSurvey::class)->create($distribution, $pm);
            $recent = $start->gt($this->realNow->copy()->subDays(12));
            foreach ($survey->interviews()->with('household')->get() as $k => $interview) {
                if ($recent && mt_rand(1, 100) > 55) {
                    continue; // still to be called
                }
                $officer = $officers[$interview->household->office_id];
                Auth::setUser($officer);
                Carbon::setTestNow($start->copy()->addDays(intdiv($k, 8))->addMinutes(mt_rand(5, 400)));
                $roll = mt_rand(1, 100);
                if ($roll <= 9) {
                    app(ManageSurvey::class)->record($interview, 'unreachable', ['method' => 'phone'], $officer);

                    continue;
                }
                if ($roll <= 12) {
                    app(ManageSurvey::class)->record($interview, 'refused', ['method' => 'phone'], $officer);

                    continue;
                }
                $full = $this->pick(['full' => 88, 'partial' => 9, 'none' => 3]);
                $pay = $fraudBudget > 0 && mt_rand(1, 1000) <= 4 ? 'yes' : 'no';
                $fraudBudget -= $pay === 'yes' ? 1 : 0;
                app(ManageSurvey::class)->record($interview, 'completed', [
                    'method' => mt_rand(1, 100) <= 90 ? 'phone' : 'visit',
                    'answers' => [
                        'received_full' => $full,
                        'quality' => (string) ($full === 'full' ? mt_rand(3, 5) : mt_rand(1, 3)),
                        'waiting_time' => $this->pick(['under_1h' => 45, '1_3h' => 42, 'over_3h' => 13]),
                        'safe_travel' => mt_rand(1, 100) <= 82 ? 'yes' : 'no',
                        'informed_by' => $this->pick(['sms' => 58, 'community' => 27, 'staff' => 12, 'other' => 3]),
                        'asked_to_pay' => $pay,
                        'knows_how_to_complain' => mt_rand(1, 100) <= 71 ? 'yes' : 'no',
                        'satisfaction' => (string) ($full === 'full' ? $this->pick(['3' => 15, '4' => 45, '5' => 40]) : $this->pick(['1' => 30, '2' => 40, '3' => 30])),
                    ],
                    'comment' => mt_rand(1, 100) <= 18 ? $comments[mt_rand(0, count($comments) - 1)] : null,
                    'payment_details' => $pay === 'yes' ? 'طلب شخص عند المدخل مبلغاً مقابل إدخال الأسرة قبل دورها (بيانات تجريبية).' : null,
                ], $officer);
            }
            if (! $recent) {
                Carbon::setTestNow($start->copy()->addDays(14));
                app(ManageSurvey::class)->close($survey);
            }
        }
        Carbon::setTestNow($this->realNow);
    }

    /** One warehouse per field office, a keeper for Khan Younis, and the two in-kind items. */
    private function setUpWarehouses(array $fieldOffices): void
    {
        InventoryItem::create(['code' => 'FP-STD', 'modality' => 'food_parcel', 'name_en' => 'Standard food parcel', 'name_ar' => 'طرد غذائي قياسي', 'unit' => 'parcel', 'unit_weight_kg' => 18.5, 'low_stock_threshold' => 150]);
        InventoryItem::create(['code' => 'HK-FAM', 'modality' => 'hygiene_kit', 'name_en' => 'Family hygiene kit', 'name_ar' => 'حقيبة نظافة عائلية', 'unit' => 'kit', 'unit_weight_kg' => 7.2, 'low_stock_threshold' => 100]);
        foreach ($fieldOffices as $governorate => $f) {
            $locality = config("aid.governorates.{$governorate}")[0];
            $this->warehouses[$governorate] = Warehouse::create(['code' => 'WH-'.substr($f['fo']->code, 3), 'office_id' => $f['fo']->id,
                'name' => 'مخزن '.__('locality.'.$locality, [], 'ar'), 'governorate' => $governorate, 'locality' => $locality]);
        }
        foreach (self::FIELD_OFFICES as [, $governorate, $en, , $login]) {
            $this->keepers[$governorate] = $this->user('Warehouse Keeper '.str_replace(' Field Office', '', $en), "warehouse.{$login}@gri.example", $fieldOffices[$governorate]['fo'], 'warehouse_keeper');
        }
    }

    /** In-kind rounds: goods arrive a few days before (when stock is short) and are sent the day before. */
    private function supply($distribution, string $site, Carbon $date): void
    {
        if ($distribution->modality->value === 'cash') {
            return;
        }
        $warehouse = $this->warehouses[$site];
        $keeper = $this->keepers[$site];
        Auth::setUser($keeper);
        $item = InventoryItem::forModality($distribution->modality->value);
        $needed = StockLedger::required($distribution);
        if ($warehouse->balanceOf($item->id) < $needed) {
            Carbon::setTestNow($date->copy()->subDays(4)->setTime(11, 0));
            $this->grn++;
            app(StockLedger::class)->receive($warehouse, $item, (int) (ceil($needed * 1.3 / 50) * 50), $keeper, [
                'reference' => sprintf('GRN-%s-%04d', $date->year, $this->grn),
                'source' => ['Fictional Food Relief Fund', 'Fictional WASH Partners Consortium', 'Fictional Regional Supplier Co.'][$this->grn % 3],
            ]);
            if (mt_rand(1, 100) <= 25) {
                app(StockLedger::class)->writeOff($warehouse, $item, 'loss', mt_rand(2, 9), 'تلف بسبب الرطوبة أثناء التخزين (بيانات تجريبية)', $keeper);
            }
        }
        Carbon::setTestNow($date->copy()->subDay()->setTime(14, 0));
        app(StockLedger::class)->dispatch($distribution, $warehouse, $keeper, null, sprintf('WB-%s-%04d', $date->year, $distribution->id));
    }

    /** [category => [weight, fictional description, fictional resolution]] */
    private const FEEDBACK = [
        'assistance_not_received' => [22, 'الأسرة مسجلة ولم تستلم الطرد في الجولة الأخيرة لأنها نزحت إلى منطقة أخرى قبل يوم التوزيع.', 'تم التحقق من القائمة وإضافة الأسرة لنقطة التوزيع الأقرب لمكان نزوحها الحالي.'],
        'redemption_code_problem' => [14, 'كود الصرف لا يعمل عند نقطة الصرف والرسالة تقول إن الكود غير صحيح.', 'تبيّن خطأ في إدخال حرفين متشابهين؛ تم الصرف بعد التحقق من القسيمة.'],
        'eligibility_inquiry' => [18, 'تسأل الأسرة عن سبب عدم إدراجها في مشروع المساعدات النقدية رغم أنها نازحة.', 'تم شرح معايير الأهلية وإحالة الأسرة لإعادة التقييم.'],
        'quality_of_assistance' => [8, 'بعض مواد الطرد الصحي ناقصة أو غير مناسبة لأطفال الأسرة.', 'تم استكمال المواد الناقصة وإبلاغ فريق المشتريات.'],
        'distribution_site' => [12, 'ازدحام شديد في نقطة التوزيع وانتظار طويل، ولا يوجد مسار خاص لكبار السن وذوي الإعاقة.', 'تم تنظيم مواعيد حسب الأحياء وتخصيص مسار لكبار السن وذوي الإعاقة.'],
        'information_request' => [12, 'استفسار عن موعد الجولة القادمة لتوزيع الطرود الغذائية في منطقة النزوح.', 'تم إبلاغ الشخص بالموعد والمكان.'],
        'suggestion' => [5, 'اقتراح بإرسال رسالة نصية قبل يوم من التوزيع بدلاً من الإعلان في الموقع فقط.', 'تم تحويل الاقتراح لفريق البرامج واعتماده في الجولات القادمة.'],
        'appreciation' => [4, 'شكر لفريق التوزيع على حسن التعامل والتنظيم.', 'تم نقل الشكر للفريق.'],
        'staff_conduct' => [3, 'شكوى من تعامل غير لائق من أحد أعضاء فريق التسجيل.', 'تمت مراجعة الشكوى مع الموارد البشرية واتخاذ الإجراء المناسب.'],
        'data_protection' => [2, 'قلق من مشاركة بيانات الأسرة مع جهات أخرى دون علمها.', 'تم شرح سياسة حماية البيانات وتأكيد عدم مشاركتها دون موافقة.'],
        'fraud' => [1, 'بلاغ عن طلب مبلغ مالي مقابل إدراج أسرة في قائمة التوزيع.', 'تم التحقيق وفق إجراءات مكافحة الاحتيال وإغلاق الملف.'],
        'sexual_exploitation_abuse' => [1, 'بلاغ حساس يتطلب متابعة مسؤول الارتباط المختص وفق إجراءات الحماية.', 'تمت المتابعة وفق إجراءات الحماية والإحالة للخدمات المختصة.'],
    ];

    /** 5. Feedback & complaints over the last ten months (fictional), handled through the Actions. */
    private function feedback(Office $co, User $cfm, User $psea, array $fieldOffices, array $households): void
    {
        $weights = array_map(fn ($c) => $c[0], self::FEEDBACK);
        $channels = ['hotline' => 35, 'whatsapp' => 25, 'help_desk' => 22, 'suggestion_box' => 8, 'community_meeting' => 6, 'staff_reported' => 4];
        $officers = array_values(array_map(fn ($f) => $f['officer'], $fieldOffices));
        $manage = app(ManageFeedbackCase::class);

        for ($i = 0; $i < 140; $i++) {
            $created = $this->realNow->copy()->subDays((int) round(300 * (1 - sqrt(mt_rand(0, 1000) / 1000))))->setTime(mt_rand(8, 15), mt_rand(0, 59));
            Carbon::setTestNow($created);
            $category = $this->pick($weights);
            $channel = $this->pick($channels);
            /** @var \App\Modules\Beneficiaries\Models\Household $household */
            [$household] = $households[mt_rand(0, count($households) - 1)];
            $intake = in_array($channel, ['help_desk', 'staff_reported', 'community_meeting'], true)
                ? $fieldOffices[$household->current_governorate]['officer'] : $cfm;
            Auth::setUser($intake);
            $anonymous = in_array($category, ['fraud', 'sexual_exploitation_abuse', 'staff_conduct'], true) ? mt_rand(1, 100) <= 60 : mt_rand(1, 100) <= 10;
            $female = mt_rand(1, 100) <= 55;

            $case = app(RegisterFeedbackCase::class)->handle([
                'office_id' => $intake->office_id,
                // Most complaints are about a project the household is in.
                'project_id' => mt_rand(1, 100) <= 80 ? $household->enrolments()->inRandomOrder()->value('project_id') : null,
                'channel' => $channel,
                'category' => $category,
                'anonymous' => $anonymous,
                'complainant_name' => ($female ? self::FIRST_F[mt_rand(0, 17)] : self::FIRST_M[mt_rand(0, 17)]).' '.self::FAMILY[mt_rand(0, 17)],
                'complainant_phone' => '+970'.(mt_rand(0, 1) ? '59' : '56').mt_rand(1000000, 9999999),
                'complainant_gender' => $female ? 'f' : 'm',
                'complainant_age_group' => ['youth', 'adult', 'adult', 'older'][mt_rand(0, 3)],
                'household_reference' => $anonymous || mt_rand(1, 100) > 60 ? null : $household->reference,
                'governorate' => $household->current_governorate,
                'description' => self::FEEDBACK[$category][1],
                'concerned_user_id' => $category === 'staff_conduct' ? $officers[mt_rand(0, count($officers) - 1)]->id : null,
            ], $intake);

            // Handling: older cases are mostly closed; recent ones are still open.
            $handler = $case->sensitivity === 'restricted' ? $psea : $cfm;
            Auth::setUser($handler);
            $age = $created->diffInDays($this->realNow);
            if ($age < 2) {
                continue; // still "received"
            }
            Carbon::setTestNow($created->copy()->addHours(mt_rand(2, 60)));
            $manage->transition($case, 'acknowledge', $handler);
            if (mt_rand(1, 100) <= 70 || $case->sensitivity !== 'normal') {
                $manage->assign($case->refresh(), $handler, $handler);
            }
            if ($category === 'distribution_site' && mt_rand(1, 100) <= 30) {
                $manage->refer($case, 'Site management committee (fictional)', null, $handler);
            }
            $sla = $case->resolve_due_at;
            $resolveAt = mt_rand(1, 100) <= 78
                ? $created->copy()->addSeconds(mt_rand(3600 * 6, (int) max(3600 * 7, $created->diffInSeconds($sla))))
                : $sla->copy()->addDays(mt_rand(1, 12));
            if ($resolveAt->gt($this->realNow) || ($age < 20 && mt_rand(1, 100) <= 50)) {
                if (mt_rand(1, 100) <= 60) {
                    Carbon::setTestNow($created->copy()->addDays(1));
                    $manage->note($case->refresh(), 'تم التواصل مع الشخص وجاري التحقق.', $handler);
                }

                continue; // open, possibly overdue
            }
            Carbon::setTestNow($resolveAt);
            $manage->transition($case->refresh(), 'resolve', $handler, ['resolution' => self::FEEDBACK[$category][2]]);
            if ($age > 7) {
                Carbon::setTestNow($resolveAt->copy()->addDays(mt_rand(1, 4)));
                $informed = $case->anonymous ? false : mt_rand(1, 100) <= 90;
                $manage->transition($case->refresh(), 'close', $handler, ['complainant_informed' => $informed, 'note' => $informed ? null : 'Phone unreachable after three attempts']);
            }
        }
        Carbon::setTestNow($this->realNow);
    }

    /** Donors and grants signed before the projects start (grant periods begin with the demo timeline). */
    private function donorsAndGrants(Office $co): void
    {
        Carbon::setTestNow($this->base->copy()->addDays(10));
        $manage = app(\App\Modules\Programmes\Actions\ManageGrants::class);
        $donors = [];
        foreach (self::DONORS as $key => [$name, $type, $country, $active]) {
            $donors[$key] = $manage->saveDonor(null, ['name' => $name, 'type' => $type, 'country' => $country, 'is_active' => true,
                'notes' => 'Fictional donor for demonstration only.'], $this->grantsOfficer);
        }
        foreach (self::GRANTS as [$donor, $reference, $title, $currency, $rate, $amount, $months, $status, $shares]) {
            $start = $status === 'closed' ? $this->base->copy()->subMonths(8) : $this->base->copy();
            $this->grants[$reference] = $manage->saveGrant(null, [
                'donor_id' => $donors[$donor]->id, 'office_id' => $co->id, 'donor_reference' => $reference, 'title' => $title,
                'amount' => $amount, 'currency' => $currency, 'exchange_rate' => $rate,
                'start_date' => $start->toDateString(), 'end_date' => $start->copy()->addMonths($months)->subDay()->toDateString(),
                'status' => $status === 'closed' ? 'active' : $status,
                'conditions' => $status === 'closed' ? null : 'Gaza Strip only. Quarterly narrative reports; financial report at the end. (Fictional terms.)',
            ], $this->grantsOfficer);
        }
        // The retail donation ended before the demo period and the donor no longer gives.
        $this->grants['HRG-CSR-24']->update(['status' => 'closed']);
        $donors['harbour']->update(['is_active' => false]);
    }

    /** Allocates each grant's share of the project budget, capped at what the grant has left. */
    private function fund(\App\Modules\Programmes\Models\Project $project, int $index): void
    {
        $manage = app(\App\Modules\Programmes\Actions\ManageGrants::class);
        foreach (self::GRANTS as [, $reference, , , $rate, , , , $shares]) {
            if (! isset($shares[$index])) {
                continue;
            }
            $grant = $this->grants[$reference]->refresh();
            $wanted = round((float) $project->budget * $shares[$index] / $rate, -3);
            $amount = min($wanted, (float) $grant->amount - $grant->allocated());
            if ($amount > 0) {
                $manage->allocate($grant, $project, $amount, $this->grantsOfficer);
            }
        }
    }

    /** Quarterly reports for each grant: earlier ones sent (one late), one overdue, the next ones scheduled. */
    private function grantReports(): void
    {
        $manage = app(\App\Modules\Programmes\Actions\ManageGrants::class);
        $late = false;
        $offset = 0;
        foreach ($this->grants as $reference => $grant) {
            if ($grant->status !== 'active') {
                continue; // nothing is owed on a grant still in negotiation or already closed
            }
            Carbon::setTestNow($grant->start_date->copy()->addDays(5)->setTime(10, 0));
            $due = $grant->start_date->copy()->addMonths(3)->addDays(10 + 3 * $offset++);
            $quarter = 1;
            while ($due->lte($grant->end_date->copy()->addDays(30))) {
                $report = $manage->addReport($grant, ['type' => 'narrative', 'title' => "Quarterly report Q{$quarter}", 'due_date' => $due->toDateString()], $this->grantsOfficer);
                $latestPast = $due->lt($this->realNow) && $due->copy()->addMonths(3)->gte($this->realNow);
                if ($latestPast && $reference === 'WASHC-GZ-031') {
                    // The WASH consortium's latest report is left unsent: it shows as late and raises the morning alert.
                } elseif ($due->lt($this->realNow->copy()->subDays(20))) {
                    // Sent a few days before the deadline; one report went in a week late.
                    $sentLate = ! $late && $quarter === 2;
                    $late = $late || $sentLate;
                    Carbon::setTestNow($due->copy()->addDays($sentLate ? 7 : -mt_rand(1, 6))->setTime(14, 0));
                    $manage->submitReport($report, $this->grantsOfficer);
                } elseif ($due->lt($this->realNow) && $reference !== 'WASHC-GZ-031') {
                    Carbon::setTestNow($due->copy()->subDays(2)->setTime(14, 0));
                    $manage->submitReport($report, $this->grantsOfficer);
                }
                Carbon::setTestNow($grant->start_date->copy()->addDays(5)->setTime(10, 0));
                $due = $due->copy()->addMonths(3);
                $quarter++;
            }
            if ($reference === 'EHPF-PS-25-0412') {
                // The pooled fund asked for a short update a week from today (shows "due soon" and the 7-day alert).
                $manage->addReport($grant, ['type' => 'combined', 'title' => 'Mid-term update for the fund board', 'due_date' => $this->realNow->copy()->addDays(7)->toDateString()], $this->grantsOfficer);
            }
            $manage->addReport($grant, ['type' => 'financial', 'title' => 'Final financial report', 'due_date' => $grant->end_date->copy()->addMonths(2)->toDateString()], $this->grantsOfficer);
        }
        Carbon::setTestNow($this->realNow);
    }

    private function user(string $name, string $email, Office $office, string $role): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => 'password',
            'office_id' => $office->id, 'email_verified_at' => now(), 'locale' => 'ar',
        ]);
        $user->assignRole($role);

        return $user;
    }
}
