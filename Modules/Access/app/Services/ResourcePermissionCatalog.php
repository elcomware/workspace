<?php

namespace Modules\Access\Services;

/**
 * Canonical permissions for migrated resources. A resource is registered with
 * its real operations, not an assumed CRUD shape. This catalog describes grant
 * candidates only: tenant, assignment scope and domain policies still apply.
 */
final class ResourcePermissionCatalog
{
    /** @var array<string, list<string>> */
    private const array OPERATIONS = [
        'access.roles' => ['view', 'create', 'update'],
        'communications.conversations' => ['view'],
        'communications.mail' => ['view'],
        'documents.entries' => ['view', 'view_all', 'create', 'update', 'review', 'finalize', 'archive', 'export'],
        'documents.brands' => ['view', 'create', 'update'],
        'documents.templates' => ['view', 'create', 'update'],
        'sales.orders' => ['view', 'create', 'confirm', 'accept', 'cancel', 'export'],
        'sales.contacts' => ['view', 'create', 'update', 'export'],
        'sales.accounts' => ['view', 'create', 'update'],
        'sales.pipeline' => ['view', 'create', 'update', 'move', 'close', 'import', 'follow_up', 'log', 'draft', 'export'],
        'sales.proposals' => ['view', 'create', 'update', 'share', 'decline', 'accept', 'draft', 'export'],
        'access.role_assignments' => ['view', 'create', 'revoke'],
        'access.individual_grants' => ['view', 'create', 'revoke'],
        'access.client_accounts' => ['view'],
        'access.client_security' => ['view', 'request_reset'],
        'access.client_projects' => ['view', 'revoke'],
        'access.client_learning' => ['view', 'suspend', 'resume', 'revoke'],
        'access.client_purchase_claims' => ['issue', 'revoke', 'revoke_binding'],
        'access.client_purchases' => ['view', 'hold', 'release', 'revoke'],
        'access.client_invitations' => ['view', 'issue', 'revoke'],
        'access.staff_security' => ['view', 'request_reset'],
        'access.staff_accounts' => ['view', 'suspend', 'reactivate'],
        'access.staff_invitations' => ['view', 'create', 'revoke'],
    ];

    /** @var list<string> */
    private const array MANAGED_OPERATIONS = ['view', 'create', 'update', 'delete'];

    /** @return array<string, string> */
    public function definitions(): array
    {
        return [
            'communications.conversations.view' => 'View shared inbox conversations',
            'communications.mail.view' => 'View the shared mail queue',
            'documents.entries.view' => 'View own documents',
            'documents.entries.view_all' => 'View all organisation documents',
            'documents.entries.create' => 'Create document drafts',
            'documents.entries.update' => 'Revise accessible documents',
            'documents.entries.review' => 'Submit document versions for review',
            'documents.entries.finalize' => 'Mark a document final',
            'documents.entries.archive' => 'Archive or reopen accessible documents',
            'documents.entries.export' => 'Export visible documents',
            'documents.entries.manage' => 'View, create and revise own documents',
            'documents.entries.*' => 'All registered document operations',
            'documents.brands.view' => 'View shared brand profiles',
            'documents.brands.create' => 'Create shared brand profiles',
            'documents.brands.update' => 'Revise shared brand profiles and default assignments',
            'documents.brands.manage' => 'View, create and update shared brand profiles',
            'documents.brands.*' => 'All registered brand profile operations',
            'documents.templates.view' => 'View shared document templates',
            'documents.templates.create' => 'Create shared document templates',
            'documents.templates.update' => 'Create revisions of shared document templates',
            'documents.templates.manage' => 'View, create and revise shared document templates',
            'documents.templates.*' => 'All registered document template operations',
            'access.client_purchase_claims.issue' => 'Prepare and replace a verified buyer claim',
            'access.client_purchase_claims.revoke' => 'Revoke a pending buyer claim',
            'access.client_purchase_claims.revoke_binding' => 'Revoke a verified buyer binding',
            'access.client_purchase_claims.*' => 'All registered buyer claim operations',
            'sales.pipeline.draft' => 'Draft sales outreach in Document Studio',
            'sales.proposals.create' => 'Create sales proposals',
            'sales.proposals.update' => 'Create revisions of existing sales proposals',
            'sales.proposals.share' => 'Share proposals for review',
            'sales.proposals.decline' => 'Record buyer proposal decline',
            'sales.proposals.accept' => 'Record buyer acceptance and sign contract',
            'sales.proposals.draft' => 'Draft branded proposal in Document Studio',
            'sales.proposals.manage' => 'View, create and revise sales proposals',
            'sales.proposals.*' => 'All registered proposal operations',
            'sales.contacts.update' => 'Update sales contact details',
            'sales.pipeline.create' => 'Create sales enquiries',
            'sales.pipeline.update' => 'Update enquiry details and ownership',
            'sales.pipeline.move' => 'Move and reopen sales leads',
            'sales.pipeline.close' => 'Close undecided sales leads',
            'sales.pipeline.import' => 'Import prospect enquiries',
            'sales.pipeline.follow_up' => 'Schedule and complete sales follow-ups',
            'sales.pipeline.log' => 'Record sales activity',
            'sales.pipeline.manage' => 'View, create and update sales enquiries',
            'sales.pipeline.*' => 'All registered pipeline operations',
            'sales.contacts.create' => 'Create sales contacts',
            'sales.contacts.manage' => 'View, create and update sales contacts',
            'sales.contacts.*' => 'All registered contact operations',
            'sales.accounts.create' => 'Create client accounts',
            'sales.accounts.update' => 'Update client account details and short codes',
            'sales.accounts.manage' => 'View, create and update client accounts',
            'sales.accounts.*' => 'All registered sales account operations',
            'sales.contacts.view' => 'View sales contacts',
            'sales.contacts.export' => 'Export visible contact rows',
            'sales.accounts.view' => 'View client accounts',
            'sales.pipeline.view' => 'View sales enquiries and pipeline',
            'sales.pipeline.export' => 'Export visible pipeline rows',
            'sales.proposals.view' => 'View sales proposals',
            'sales.proposals.export' => 'Export visible proposal rows',
            'sales.orders.view' => 'View sales orders',
            'sales.orders.create' => 'Create sales order requests',
            'sales.orders.confirm' => 'Confirm sales order terms',
            'sales.orders.accept' => 'Record buyer order acceptance',
            'sales.orders.cancel' => 'Cancel unaccepted sales orders',
            'sales.orders.export' => 'Export visible sales order rows',
            'sales.orders.manage' => 'View and create sales order requests',
            'sales.orders.*' => 'All registered sales order operations',
            'access.client_accounts.manage' => 'Manage client accounts (view only)',
            'access.client_accounts.*' => 'All registered client account operations',
            'access.client_projects.manage' => 'Manage client project access (view only)',
            'access.client_projects.*' => 'All registered client project access operations',
            'access.client_learning.manage' => 'Manage client learning access (view only)',
            'access.client_learning.*' => 'All registered client learning access operations',
            'access.staff_security.manage' => 'Manage staff security (view only)',
            'access.staff_security.*' => 'All registered staff security operations',
            'access.staff_invitations.view' => 'View staff invitations',
            'access.staff_invitations.create' => 'Create staff invitations within delegated authority',
            'access.staff_invitations.revoke' => 'Revoke pending staff invitations',
            'access.staff_invitations.manage' => 'View and create staff invitations',
            'access.staff_invitations.*' => 'All registered staff invitation operations',
            'access.client_accounts.view' => 'View client account associations',
            'access.client_security.view' => 'View client security controls',
            'access.client_security.request_reset' => 'Request password reset instructions for a verified client account',
            'access.client_security.manage' => 'Manage client security (view only)',
            'access.client_security.*' => 'All registered client security operations',
            'access.client_projects.view' => 'View client project access records',
            'access.client_projects.revoke' => 'Revoke client project access',
            'access.client_learning.view' => 'View client learning access records',
            'access.client_purchases.view' => 'View client digital purchase access records',
            'access.client_invitations.view' => 'View client invitations',
            'access.client_invitations.issue' => 'Issue client invitations',
            'access.client_invitations.revoke' => 'Revoke client invitations',
            'access.client_invitations.manage' => 'Manage client invitations (view only)',
            'access.client_invitations.*' => 'All registered client invitation operations',
            'access.client_purchases.hold' => 'Hold client digital purchase access',
            'access.client_purchases.release' => 'Release client digital purchase hold',
            'access.client_purchases.revoke' => 'Revoke client digital purchase access',
            'access.client_purchases.manage' => 'Manage client digital purchase access (view only)',
            'access.client_purchases.*' => 'All registered client digital purchase access operations',
            'access.client_learning.suspend' => 'Suspend client learning access',
            'access.client_learning.resume' => 'Resume client learning access',
            'access.client_learning.revoke' => 'Revoke client learning access',
            'access.staff_security.view' => 'View staff security controls',
            'access.staff_security.request_reset' => 'Request password reset instructions for an active staff account',
            'access.staff_accounts.view' => 'View staff accounts',
            'access.staff_accounts.suspend' => 'Suspend staff organisation memberships',
            'access.staff_accounts.reactivate' => 'Reactivate suspended staff memberships',
            'access.staff_accounts.manage' => 'View staff accounts',
            'access.staff_accounts.*' => 'All registered staff account operations',
            'access.roles.view' => 'View staff role definitions',
            'access.roles.create' => 'Create staff role definitions',
            'access.roles.update' => 'Update staff role permissions',
            'access.roles.manage' => 'View, create and update staff role definitions',
            'access.roles.*' => 'All registered staff role operations',
            'access.role_assignments.view' => 'View staff role assignments',
            'access.role_assignments.create' => 'Assign staff roles within the permitted scope',
            'access.role_assignments.revoke' => 'End staff role assignments',
            'access.role_assignments.manage' => 'View and create staff role assignments',
            'access.role_assignments.*' => 'All registered staff role assignment operations',
            'access.individual_grants.view' => 'View individual staff permission grants',
            'access.individual_grants.create' => 'Grant a specific staff permission',
            'access.individual_grants.revoke' => 'Revoke an individual staff permission grant',
            'access.individual_grants.manage' => 'View and create individual staff permission grants',
            'access.individual_grants.*' => 'All registered individual grant operations',
        ];
    }

    /** @return list<string> */
    public function concreteRequirements(): array
    {
        $requirements = [];
        foreach (self::OPERATIONS as $resource => $operations) {
            foreach ($operations as $operation) {
                $requirements[] = $resource.'.'.$operation;
            }
        }

        return $requirements;
    }

    /** @return list<string> Concrete operation, then same-resource convenience grants. */
    public function eligibleGrants(string $requirement): array
    {
        $parts = explode('.', $requirement);
        if (count($parts) !== 3) {
            return [];
        }

        $resource = $parts[0].'.'.$parts[1];
        $operation = $parts[2];
        if (! in_array($operation, self::OPERATIONS[$resource] ?? [], true)) {
            return [];
        }

        $codes = [$requirement];
        if (in_array($operation, self::MANAGED_OPERATIONS, true)) {
            $codes[] = $resource.'.manage';
        }
        $codes[] = $resource.'.*';

        return $codes;
    }

    public function registeredGrant(string $code): bool
    {
        $parts = explode('.', $code);
        if (count($parts) !== 3) {
            return false;
        }

        $resource = $parts[0].'.'.$parts[1];
        $action = $parts[2];
        $operations = self::OPERATIONS[$resource] ?? [];

        return $operations !== [] && (in_array($action, $operations, true)
            || $action === '*'
            || ($action === 'manage' && array_intersect($operations, self::MANAGED_OPERATIONS) !== []));
    }
}
