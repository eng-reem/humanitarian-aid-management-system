<?php

namespace App\Modules\Organisation\Actions;

use App\Models\User;
use App\Modules\Core\Exceptions\BusinessRuleException;
use App\Modules\Core\Support\Audit;
use App\Modules\Organisation\Models\Office;
use Illuminate\Support\Facades\DB;

/**
 * Creates and changes user accounts. One role per user in this release.
 * Granting system_admin or the restricted-feedback role is flagged in the audit log (SOD-6).
 */
class ManageUser
{
    /** Office type each role must sit in (null = any). */
    public const ROLE_OFFICE = [
        'system_admin' => null,
        'viewer' => null,
        'country_director' => 'country',
        'project_manager' => 'country',
        'grants_officer' => null,
        'cfm_officer' => null,
        'cfm_focal_point_restricted' => 'country',
        'warehouse_keeper' => 'field',
        'field_officer' => 'field',
    ];

    public const PRIVILEGED = ['system_admin', 'cfm_focal_point_restricted'];

    public function create(array $data, User $by): User
    {
        $this->checkRoleOffice($data['role'], (int) $data['office_id']);

        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'], 'email' => strtolower($data['email']), 'password' => $data['password'],
                'office_id' => $data['office_id'], 'locale' => $data['locale'] ?? 'ar', 'is_active' => true,
                'email_verified_at' => now(),
            ]);
            $user->syncRoles([$data['role']]);
            Audit::record('user.created', $user, ['role' => $data['role'], 'office_id' => $user->office_id]);
            $this->flagPrivileged($user, $data['role'], null);

            return $user;
        });
    }

    public function update(User $user, array $data, User $by): User
    {
        $currentRole = $user->getRoleNames()->first();
        $role = $data['role'] ?? $currentRole;
        $active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $user->is_active !== false;
        $officeId = (int) ($data['office_id'] ?? $user->office_id);

        // Nobody can lock themselves out or remove their own rights.
        if ($user->is($by) && (! $active || $role !== $currentRole || $officeId !== $user->office_id)) {
            throw new BusinessRuleException('cannot_change_self');
        }
        // There must always be at least one active administrator.
        if ($currentRole === 'system_admin' && ($role !== 'system_admin' || ! $active)
            && User::role('system_admin')->where('is_active', true)->whereKeyNot($user->id)->doesntExist()) {
            throw new BusinessRuleException('last_admin');
        }
        $this->checkRoleOffice($role, $officeId);

        return DB::transaction(function () use ($user, $data, $role, $currentRole, $active, $officeId) {
            $user->fill(array_filter([
                'name' => $data['name'] ?? null,
                'email' => isset($data['email']) ? strtolower($data['email']) : null,
                'locale' => $data['locale'] ?? null,
                'password' => $data['password'] ?? null,
            ], fn ($v) => $v !== null));
            $user->office_id = $officeId;
            $wasActive = $user->is_active !== false;
            $user->is_active = $active;
            $user->save();
            if ($role !== $currentRole) {
                $user->syncRoles([$role]);
                $this->flagPrivileged($user, $role, $currentRole);
            }
            if ($wasActive && ! $active) {
                // Deactivation ends every session and API token at once.
                $user->tokens()->delete();
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            Audit::record($wasActive && ! $active ? 'user.deactivated' : (! $wasActive && $active ? 'user.reactivated' : 'user.updated'), $user, [
                'fields' => array_values(array_diff(array_keys($user->getChanges()), ['updated_at', 'password', 'remember_token'])),
                'password_reset' => isset($data['password']),
                'role' => $role !== $currentRole ? [$currentRole, $role] : null,
            ]);

            return $user;
        });
    }

    private function checkRoleOffice(string $role, int $officeId): void
    {
        $type = self::ROLE_OFFICE[$role] ?? null;
        if ($type && Office::whereKey($officeId)->value('type') !== $type) {
            throw new BusinessRuleException('role_office_mismatch');
        }
    }

    private function flagPrivileged(User $user, string $role, ?string $previous): void
    {
        if (in_array($role, self::PRIVILEGED, true) && $role !== $previous) {
            Audit::record('user.privileged_role_granted', $user, ['role' => $role]);
        }
    }
}
