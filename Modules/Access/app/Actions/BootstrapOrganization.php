<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Numbering\NumberingSchemes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Access\Models\RoleAssignment;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\ResourcePermissionCatalog;

final class BootstrapOrganization
{
    /** @var array<string, string> */
    private const array PERMISSIONS = [
        'access.manage' => 'Full organisation access administration',
        'units.manage' => 'Create and reorganise locations and business units',
        'teams.manage' => 'Create teams and manage team memberships',
        'roles.manage' => 'Create roles, sync permissions and assign member roles',
        'invitations.manage' => 'Invite new members to the organisation',
        'members.manage' => 'Activate or suspend organisation members',
        'approvals.request' => 'Submit approval requests to colleagues',
        'approvals.decide' => 'Review and decide assigned approval steps',
        'audit.view' => 'Inspect the organisation audit event trail',
        'publishing.manage' => 'Manage sites, locales, pages, drafts, menus and questionnaires',
        'publishing.publish' => 'Publish and roll back localized page versions',
        'catalogue.manage' => 'Manage service groups, offers, prices and deliverables',
        'marketing.manage' => 'Manage marketing campaigns and lead attribution',
        'learning.manage' => 'Manage learning curriculum and its reviewed releases',
        'delivery.manage' => 'Manage projects, baselines, forecasts, boards, tasks, risks, change requests and deliverables',
        'portal.manage' => 'Grant and revoke client portal access to projects',
        'support.manage' => 'Manage project threads, messages and client support tickets',
        'communications.manage' => 'Queue outgoing mail dispatches and manage member notifications',
        'people.manage' => 'Manage positions, recruitment, employees, contracts, onboarding and leave',
        'payroll.manage' => 'Manage pay components, rules, employee benefits, pay runs and payslips',
        'strategy.manage' => 'Manage strategic plans, annual plans, objectives, indicators, stakeholders and offer strategies',
        'performance.manage' => 'Manage review cycles, rating bands, appraisals, evaluations and review decisions',
        'operations.manage' => 'Manage purchase orders and vendor procurement',
        'finance.manage' => 'Manage fiscal periods, chart of accounts, journal posting, invoices, payments, vouchers, fixed assets and banking',
        'entities.manage' => 'Create and edit legal entities and choose their jurisdiction pack',
        'integrations.manage' => 'Manage external integrations, sync events, task links and outbox events',
        'reporting.manage' => 'Manage saved reports and execute report runs against approved sources',
    ];

    /** @var array<string, array{title: string, permissions: array<int, string>}> */
    private const array BASELINE_ROLES = [
        'executive_director' => [
            'title' => 'Executive Director',
            'permissions' => [
                'access.manage',
                'units.manage',
                'teams.manage',
                'roles.manage',
                'invitations.manage',
                'members.manage',
                'approvals.request',
                'approvals.decide',
                'audit.view',
                'publishing.manage',
                'publishing.publish',
                'catalogue.manage',
                'marketing.manage',
                'delivery.manage',
                'learning.manage',
                'portal.manage',
                'support.manage',
                'communications.manage',
                'people.manage',
                'payroll.manage',
                'strategy.manage',
                'performance.manage',
                'operations.manage',
                'finance.manage',
                'entities.manage',
                'integrations.manage',
                'reporting.manage',
            ],
        ],
        'operations_officer' => [
            'title' => 'Operations Officer',
            'permissions' => ['units.manage', 'teams.manage', 'approvals.request', 'approvals.decide', 'audit.view', 'catalogue.manage', 'delivery.manage', 'portal.manage', 'support.manage', 'communications.manage', 'strategy.manage', 'operations.manage', 'integrations.manage', 'reporting.manage'],
        ],
        'people_officer' => [
            'title' => 'People Officer',
            'permissions' => ['teams.manage', 'invitations.manage', 'members.manage', 'approvals.request', 'approvals.decide', 'people.manage', 'performance.manage'],
        ],
        'finance_officer' => [
            'title' => 'Finance Officer',
            'permissions' => ['approvals.request', 'approvals.decide', 'audit.view', 'payroll.manage', 'finance.manage', 'entities.manage'],
        ],
        'cms_editor' => [
            'title' => 'CMS Editor',
            'permissions' => ['approvals.request', 'publishing.manage', 'marketing.manage', 'communications.manage'],
        ],
        'member' => [
            'title' => 'Member',
            'permissions' => ['approvals.request'],
        ],
        'volunteer' => [
            'title' => 'Volunteer',
            'permissions' => [],
        ],
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NumberingSchemes $numbering,
    ) {}

    public function handle(User $founder, string $name, ?string $slug = null, string $currency = 'XOF'): Organization
    {
        $resolvedSlug = Str::slug($slug !== null && trim($slug) !== '' ? $slug : $name);
        if ($resolvedSlug === '') {
            $resolvedSlug = 'org-'.Str::lower(Str::random(6));
        }

        return DB::transaction(function () use ($founder, $name, $resolvedSlug, $currency): Organization {
            $organization = Organization::create([
                'name' => trim($name),
                'slug' => $resolvedSlug,
                'currency' => Str::upper($currency),
            ]);

            $membership = Membership::create([
                'organization_id' => $organization->id,
                'user_id' => $founder->id,
                'status' => 'active',
            ]);

            LegalEntity::create([
                'organization_id' => $organization->id,
                'name' => trim($name),
                'code' => LegalEntity::nextCode($organization->id, 'TG'),
                'legal_form' => 'OTHER',
                'country' => 'TG',
                'currency' => Str::upper($currency),
                'pack_code' => 'TG',
                'fiscal_year_start_month' => 1,
                'tax_id' => null,
                'registration_number' => null,
                'address' => null,
                'is_primary' => true,
                'status' => 'active',
            ]);

            $this->numbering->ensureDefaults($organization->id);

            MemberProfile::create([
                'organization_id' => $organization->id,
                'member_id' => $membership->id,
                'display_name' => Str::limit($founder->name, 120, ''),
                'theme' => 'light',
                'notify' => ['approvals' => true, 'invitations' => true],
            ]);

            /** @var array<string, Permission> $permissions */
            $permissions = [];
            foreach (self::PERMISSIONS + (new ResourcePermissionCatalog)->definitions() as $code => $description) {
                $permissions[$code] = Permission::create([
                    'organization_id' => $organization->id,
                    'code' => $code,
                    'description' => $description,
                ]);
            }

            /** @var array<string, Role> $rolesByCode */
            $rolesByCode = [];
            foreach (self::BASELINE_ROLES as $code => $definition) {
                $role = Role::create([
                    'organization_id' => $organization->id,
                    'code' => $code,
                    'title' => $definition['title'],
                ]);

                $attach = [];
                $permissionCodes = $definition['permissions'];
                if (in_array('access.manage', $permissionCodes, true) || in_array('roles.manage', $permissionCodes, true)) {
                    $permissionCodes = array_merge($permissionCodes, array_filter((new ResourcePermissionCatalog)->concreteRequirements(), fn (string $permission): bool => str_starts_with($permission, 'access.roles.') || str_starts_with($permission, 'access.role_assignments.') || str_starts_with($permission, 'access.individual_grants.')));
                }
                if (in_array($code, ['executive_director', 'operations_officer'], true)) {
                    $permissionCodes = array_merge($permissionCodes, array_filter((new ResourcePermissionCatalog)->concreteRequirements(), fn (string $permission): bool => str_starts_with($permission, 'sales.') || str_starts_with($permission, 'access.client_purchase_claims.')));
                }
                if (in_array('access.manage', $permissionCodes, true)) {
                    $permissionCodes = array_merge($permissionCodes, ['access.staff_security.view', 'access.staff_security.request_reset', 'access.client_accounts.view', 'access.client_security.view', 'access.client_security.request_reset', 'access.client_projects.view', 'access.client_projects.revoke', 'access.client_learning.view', 'access.client_learning.suspend', 'access.client_learning.resume', 'access.client_learning.revoke', 'access.client_purchases.view', 'access.client_purchases.hold', 'access.client_purchases.release', 'access.client_purchases.revoke', 'access.client_invitations.view', 'access.client_invitations.issue', 'access.client_invitations.revoke']);
                }
                if (in_array('access.manage', $permissionCodes, true) || in_array('members.manage', $permissionCodes, true)) {
                    $permissionCodes = array_merge($permissionCodes, ['access.staff_accounts.view', 'access.staff_accounts.suspend', 'access.staff_accounts.reactivate']);
                }
                if (in_array('access.manage', $permissionCodes, true) || in_array('invitations.manage', $permissionCodes, true)) {
                    $permissionCodes = array_merge($permissionCodes, ['access.staff_invitations.view', 'access.staff_invitations.create', 'access.staff_invitations.revoke']);
                }
                if (in_array($code, ['executive_director', 'operations_officer', 'cms_editor'], true)) {
                    $permissionCodes = array_merge($permissionCodes, ['communications.conversations.view', 'communications.mail.view']);
                }
                if ($code !== 'volunteer') {
                    $permissionCodes = array_merge($permissionCodes, ['documents.entries.view', 'documents.brands.view', 'documents.templates.view']);
                }
                if (in_array($code, ['executive_director', 'operations_officer', 'cms_editor'], true)) {
                    $permissionCodes = array_merge($permissionCodes, array_filter((new ResourcePermissionCatalog)->concreteRequirements(), fn (string $permission): bool => str_starts_with($permission, 'documents.') && $permission !== 'documents.entries.view_all'));
                }
                if ($code === 'executive_director') {
                    $permissionCodes[] = 'documents.entries.view_all';
                }
                foreach ($permissionCodes as $permCode) {
                    $attach[$permissions[$permCode]->id] = ['organization_id' => $organization->id];
                }
                if ($attach !== []) {
                    $role->permissions()->attach($attach);
                }

                $rolesByCode[$code] = $role;
            }

            RoleAssignment::create([
                'organization_id' => $organization->id,
                'member_id' => $membership->id,
                'role_id' => $rolesByCode['executive_director']->id,
                'unit_id' => null,
                'granted_by' => $membership->id,
                'starts' => now()->subMinute(),
                'ends' => null,
            ]);

            $this->audit->record(
                $organization,
                $membership,
                'organization.bootstrapped',
                'organization',
                $organization->id,
                ['slug' => $organization->slug, 'currency' => $organization->currency],
            );

            return $organization;
        });
    }
}
