<?php

return [
    // Separate keys from APP_KEY (ADR-0006). Generate with: php artisan aid:keys
    'data_key' => env('AID_DATA_KEY'),
    'blind_index_key' => env('AID_BLIND_INDEX_KEY'),
    // Agreed with partner agencies (the same value everywhere) to exchange hashed ID lists.
    // Leave empty to switch coordination off. Never the same as the keys above.
    'coordination_key' => env('AID_COORDINATION_KEY', ''),
    // Two deliveries of the same type within this many days count as an overlap.
    'coordination_window_days' => (int) env('AID_COORDINATION_WINDOW_DAYS', 30),

    // Characters used in redemption codes: no 0/O, 1/I/L to avoid reading mistakes.
    'code_alphabet' => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789',
    'code_length' => 8,

    // Operating context: the Gaza Strip.
    'country_code' => 'PS',
    'code_prefix' => 'GZ',          // used in references: GRI-GZ-2026-001, HH-GZ-000001
    'currency' => 'ILS',            // every amount in the system is in Israeli new shekels
    'currency_symbol' => '₪',
    'phone_country_code' => '970',  // Palestinian mobile numbers are stored normalised as 970 5X XXX XXXX

    // Governorates of the Gaza Strip (north → south) and their main localities.
    // Codes are stored in the database; names come from lang/{ar,en}.json.
    'governorates' => [
        'north_gaza' => ['jabalia', 'jabalia_camp', 'beit_lahia', 'beit_hanoun', 'um_al_nasr'],
        'gaza' => ['rimal', 'shujaiya', 'zeitoun', 'sheikh_radwan', 'tal_al_hawa', 'shati_camp', 'nasr', 'sabra'],
        'middle_area' => ['deir_al_balah_city', 'deir_al_balah_camp', 'nuseirat', 'nuseirat_camp', 'bureij', 'maghazi', 'zawaida', 'al_musaddar', 'wadi_al_salqa'],
        'khan_younis' => ['khan_younis_city', 'khan_younis_camp', 'bani_suheila', 'abasan', 'khuzaa', 'al_qarara', 'al_mawasi'],
        'rafah' => ['rafah_city', 'shaboura', 'tal_al_sultan', 'al_shouka'],
    ],

    // Governorates where people can no longer live: allowed as place of ORIGIN,
    // not as CURRENT (displacement) location. Edit as the situation changes.
    'inaccessible_governorates' => ['rafah'],

    // Project indicators a target can be set for. "count" grows over the project;
    // "percent" is a quality bar (e.g. 90% received their full entitlement).
    'indicators' => [
        'households_reached' => ['type' => 'count'],
        'individuals_reached' => ['type' => 'count'],
        'female_headed_reached' => ['type' => 'count'],
        'food_parcels_delivered' => ['type' => 'count'],
        'hygiene_kits_delivered' => ['type' => 'count'],
        'cash_disbursed' => ['type' => 'count', 'unit' => 'ILS'],
        'received_full_rate' => ['type' => 'percent'],
        'satisfied_rate' => ['type' => 'percent'],
        'complaints_on_time_rate' => ['type' => 'percent'],
    ],

    // Personal data is erased this many months after the last project a household was in has
    // ended (and complainant contacts after a complaint is closed). Statistics are kept.
    'retention_months' => (int) env('AID_RETENTION_MONTHS', 24),

    /*
     * Two-step sign-in (authenticator app). Every user can turn it on; for these roles it is
     * required when enforced: they are sent to set it up before they can use the system, and
     * the API refuses them new tokens until they have. Kept off in the local demo (.env).
     */
    'two_factor' => [
        'enforce' => (bool) env('AID_ENFORCE_2FA', true),
        // As in docs/07-roles-and-permissions.md §8 (auditor and im_officer join when those roles exist).
        'required_roles' => ['system_admin', 'cfm_officer', 'cfm_focal_point_restricted'],
        'challenge_minutes' => 5,
    ],

    // Where a household is living now.
    'shelter_types' => ['own_home', 'damaged_home', 'host_family', 'rented', 'collective_centre', 'tent_camp', 'other'],

    // Donors and grants. Currencies a grant can be signed in; project budgets stay in shekels.
    'donor_types' => ['government', 'multilateral', 'foundation', 'private', 'other'],
    'grant_currencies' => ['ILS', 'USD', 'EUR', 'GBP', 'CHF'],
    'grant_report_types' => ['narrative', 'financial', 'combined'],

    // Household members: relationship to the head, and why someone left the household.
    'relationships' => ['spouse', 'child', 'parent', 'sibling', 'grandchild', 'grandparent', 'in_law', 'other_relative', 'unrelated'],
    'member_leave_reasons' => ['moved_out', 'married', 'deceased', 'separated', 'other'],

    // Feedback & complaints (CFM). Categories in "restricted" are seen only by restricted focal points (CFM-R2).
    'feedback' => [
        'channels' => ['hotline', 'whatsapp', 'help_desk', 'suggestion_box', 'community_meeting', 'staff_reported', 'email', 'monitoring_call'],
        'categories' => [
            // category => [sensitivity, default priority]
            'assistance_not_received' => ['normal', 'high'],
            'redemption_code_problem' => ['normal', 'high'],
            'eligibility_inquiry' => ['normal', 'normal'],
            'quality_of_assistance' => ['normal', 'normal'],
            'distribution_site' => ['normal', 'normal'],
            'information_request' => ['normal', 'low'],
            'suggestion' => ['normal', 'low'],
            'appreciation' => ['normal', 'low'],
            'staff_conduct' => ['sensitive', 'high'],
            'data_protection' => ['sensitive', 'high'],
            'fraud' => ['restricted', 'urgent'],
            'sexual_exploitation_abuse' => ['restricted', 'urgent'],
        ],
        // Working days (CFM-R5). Restricted cases are acknowledged within 1 day.
        'sla' => [
            'acknowledge' => ['low' => 3, 'normal' => 3, 'high' => 2, 'urgent' => 1],
            'resolve' => ['low' => 14, 'normal' => 14, 'high' => 7, 'urgent' => 3],
        ],
        'weekend' => [5],  // Friday (Carbon: 0 = Sunday … 6 = Saturday)
    ],

    // Text messages to beneficiaries. The "log" driver never sends anything: it records
    // the message (code masked) in the application log. A real gateway implements SmsGateway.
    'sms' => [
        'driver' => env('AID_SMS_DRIVER', 'log'),
        'sender' => env('AID_SMS_SENDER', 'GRI'),
        'max_code_resends' => 3,   // per household per distribution
    ],

    // Demo accounts listed on the login page. Shown ONLY when APP_ENV=local and the flag is on;
    // never in production. All use the password "password" (seeded, fictional).
    'demo_logins' => env('AID_SHOW_DEMO_LOGINS', true),
];
