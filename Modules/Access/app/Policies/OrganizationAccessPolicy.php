<?php

namespace Modules\Access\Policies;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Modules\Access\Services\AccessContext;

final class OrganizationAccessPolicy
{
    public function __construct(private readonly AccessContext $access) {}

    public function view(User $actor, Organization $organization): Response
    {
        return $this->access->activeMembership($actor, $organization) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manageUnits(User $actor, Organization $organization, ?int $unitId = null): Response
    {
        return $this->check($actor, $organization, 'units.manage', $unitId);
    }

    public function manageTeams(User $actor, Organization $organization, ?int $unitId = null): Response
    {
        return $this->check($actor, $organization, 'teams.manage', $unitId);
    }

    public function manageOrganisation(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.manage');
    }

    public function manageRoles(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'roles.manage');
    }

    public function viewStaffAccounts(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_accounts.view');
    }

    public function viewClientAccounts(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_accounts.view');
    }

    public function viewClientSecurity(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_security.view');
    }

    public function requestClientPasswordReset(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_security.request_reset');
    }

    public function viewClientProjects(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_projects.view');
    }

    public function revokeClientProjects(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_projects.revoke');
    }

    public function viewClientInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_invitations.view');
    }

    public function issueClientInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_invitations.issue');
    }

    public function revokeClientInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_invitations.revoke');
    }

    public function viewClientPurchases(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_purchases.view');
    }

    public function holdClientPurchases(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_purchases.hold');
    }

    public function releaseClientPurchases(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_purchases.release');
    }

    public function revokeClientPurchases(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_purchases.revoke');
    }

    public function viewClientLearning(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_learning.view');
    }

    public function suspendClientLearning(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_learning.suspend');
    }

    public function resumeClientLearning(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_learning.resume');
    }

    public function revokeClientLearning(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.client_learning.revoke');
    }

    public function viewStaffSecurity(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_security.view');
    }

    public function requestStaffPasswordReset(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_security.request_reset');
    }

    public function suspendStaffAccount(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_accounts.suspend');
    }

    public function reactivateStaffAccount(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_accounts.reactivate');
    }

    public function viewRoles(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.roles.view');
    }

    public function createRoles(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.roles.create');
    }

    public function updateRoles(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.roles.update');
    }

    public function viewRoleAssignments(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.role_assignments.view');
    }

    public function createRoleAssignments(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.role_assignments.create');
    }

    public function revokeRoleAssignments(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.role_assignments.revoke');
    }

    public function viewIndividualGrants(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.individual_grants.view');
    }

    public function createIndividualGrant(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.individual_grants.create');
    }

    public function revokeIndividualGrant(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.individual_grants.revoke');
    }

    public function viewStaffInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_invitations.view');
    }

    public function createStaffInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_invitations.create');
    }

    public function revokeStaffInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'access.staff_invitations.revoke');
    }

    public function manageInvitations(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'invitations.manage');
    }

    public function manageMembers(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'members.manage');
    }

    public function requestApproval(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'approvals.request');
    }

    public function decideApproval(User $actor, Organization $organization): Response
    {
        return $this->access->activeMembership($actor, $organization) !== null
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    public function manageEntities(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'entities.manage');
    }

    public function viewAudit(User $actor, Organization $organization): Response
    {
        return $this->check($actor, $organization, 'audit.view');
    }

    private function check(User $actor, Organization $organization, string $permission, ?int $unitId = null): Response
    {
        if ($this->access->activeMembership($actor, $organization) === null) {
            return Response::denyAsNotFound();
        }

        return $this->access->hasPermission($actor, $organization, $permission, $unitId)
            ? Response::allow()
            : Response::deny('You do not have permission to perform this action.');
    }
}
