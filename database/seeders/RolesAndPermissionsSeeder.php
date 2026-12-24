<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Roles × permissions (subset of doc 07 implemented in this release). */
class RolesAndPermissionsSeeder extends Seeder
{
    public const MATRIX = [
        // Admins hold everything EXCEPT restricted feedback (SEA, fraud): BR-CFM-3.
        'system_admin' => ['*'],
        'country_director' => [
            'projects.view', 'projects.approve', 'projects.lifecycle',
            'beneficiaries.view', 'distributions.view', 'reports.view', 'reports.export', 'core.audit.view',
            'feedback.create', 'feedback.statistics.view', 'data_quality.view', 'inventory.view', 'monitoring.view',
        ],
        'project_manager' => [
            'projects.view', 'projects.create', 'projects.update', 'projects.lifecycle',
            'beneficiaries.view', 'beneficiaries.pii.view', 'beneficiaries.sensitive.reveal', 'beneficiaries.update',
            'beneficiaries.enrolments.decide',
            'distributions.view', 'distributions.manage', 'distributions.lifecycle', 'reports.view',
            'reports.export', 'beneficiaries.pii.export', 'feedback.create', 'data_quality.view', 'data_quality.review',
            'inventory.view', 'inventory.manage', 'inventory.warehouses.manage',
            'monitoring.view', 'monitoring.manage', 'monitoring.collect', 'beneficiaries.lookup', 'beneficiaries.erase', 'coordination.manage',
        ],
        'field_officer' => [
            'projects.view',
            'beneficiaries.view', 'beneficiaries.pii.view', 'beneficiaries.sensitive.reveal',
            'beneficiaries.register', 'beneficiaries.update', 'beneficiaries.enrolments.verify',
            'distributions.view', 'distributions.receipts.record', 'reports.view', 'feedback.create', 'data_quality.view',
            'inventory.view', 'monitoring.view', 'monitoring.collect', 'beneficiaries.lookup',
        ],
        // Runs a field warehouse: receives goods, sends them to distributions, records losses.
        'warehouse_keeper' => ['projects.view', 'distributions.view', 'inventory.view', 'inventory.manage', 'feedback.create'],
        'viewer' => ['projects.view', 'distributions.view', 'reports.view'],
        // Donors, grants, allocations and donor report deadlines (doc 07 §8, GO).
        'grants_officer' => ['projects.view', 'projects.donors.manage', 'projects.grants.manage', 'reports.view'],
        // Feedback & complaints: normal and sensitive cases.
        'cfm_officer' => [
            'reports.view', 'feedback.create', 'feedback.view', 'feedback.sensitive.view', 'feedback.manage',
            'feedback.contact.reveal', 'feedback.statistics.view', 'beneficiaries.lookup',
        ],
        // Designated PSEA / fraud focal point: the only role that sees restricted cases.
        'cfm_focal_point_restricted' => [
            'reports.view', 'feedback.create', 'feedback.view', 'feedback.sensitive.view', 'feedback.manage',
            'feedback.contact.reveal', 'feedback.statistics.view', 'feedback.restricted.view', 'feedback.restricted.manage', 'beneficiaries.lookup',
        ],
    ];

    public const PERMISSIONS = [
        'projects.view', 'projects.create', 'projects.update', 'projects.approve', 'projects.lifecycle',
        'beneficiaries.view', 'beneficiaries.pii.view', 'beneficiaries.sensitive.reveal', 'beneficiaries.register',
        'beneficiaries.update', 'beneficiaries.enrolments.verify', 'beneficiaries.enrolments.decide',
        'distributions.view', 'distributions.manage', 'distributions.lifecycle', 'distributions.receipts.record',
        'reports.view', 'reports.export', 'beneficiaries.pii.export', 'core.audit.view', 'core.users.manage',
        'feedback.create', 'feedback.view', 'feedback.sensitive.view', 'feedback.manage', 'feedback.contact.reveal',
        'feedback.statistics.view', 'feedback.restricted.view', 'feedback.restricted.manage',
        'data_quality.view', 'data_quality.review', 'inventory.view', 'inventory.manage', 'inventory.warehouses.manage',
        'monitoring.view', 'monitoring.manage', 'monitoring.collect', 'beneficiaries.lookup', 'beneficiaries.erase', 'coordination.manage',
        'projects.donors.manage', 'projects.grants.manage',
    ];

    public const RESTRICTED = ['feedback.restricted.view', 'feedback.restricted.manage'];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (self::PERMISSIONS as $name) {
            Permission::findOrCreate($name, 'web');
        }
        foreach (self::MATRIX as $role => $permissions) {
            Role::findOrCreate($role, 'web')->syncPermissions($permissions === ['*'] ? array_values(array_diff(self::PERMISSIONS, self::RESTRICTED)) : $permissions);
        }
    }
}
