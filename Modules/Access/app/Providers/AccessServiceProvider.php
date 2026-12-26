<?php

namespace Modules\Access\Providers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ApprovalDecisions;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ClientSecurityHistory;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\MembershipRoles;
use App\Contracts\Access\MembershipScopes;
use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Access\OrganizationLocations;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Access\OrganizationUnits;
use App\Contracts\Access\PendingApprovals;
use App\Contracts\Access\ProcurementApprovals;
use App\Contracts\Access\ReviewScopeDirectory;
use App\Contracts\Calendar\AccountingYears;
use App\Contracts\Calendar\CompanyReportingYears;
use App\Models\Organization;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Gate;
use Modules\Access\Http\Middleware\ResolveOrganizationMembership;
use Modules\Access\Policies\OrganizationAccessPolicy;
use Modules\Access\Queries\AccessHistory;
use Modules\Access\Services\AccessContext;
use Modules\Access\Services\AuditLogger;
use Modules\Access\Services\Contracts\ApprovalDecisionDesk;
use Modules\Access\Services\Contracts\ApprovalDirectory;
use Modules\Access\Services\Contracts\ApprovalQueue;
use Modules\Access\Services\Contracts\ContactDetailsDirectory;
use Modules\Access\Services\Contracts\DatabaseAccountingYears;
use Modules\Access\Services\Contracts\DatabaseCompanyReportingYears;
use Modules\Access\Services\Contracts\LegalEntityDirectory;
use Modules\Access\Services\Contracts\LocationDirectory;
use Modules\Access\Services\Contracts\OrganizationProvisioner;
use Modules\Access\Services\Contracts\OrganizationReviewScopeDirectory;
use Modules\Access\Services\Contracts\OrganizationUnitDirectory;
use Modules\Access\Services\Contracts\ProcurementApprovalDirectory;
use Modules\Access\Services\Contracts\ProfileMemberDirectory;
use Modules\Access\Services\MembershipRoleDirectory;
use Modules\Access\Services\MembershipScopeDirectory;
use Nwidart\Modules\Support\ModuleServiceProvider;

class AccessServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Access';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'access';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /**
     * Core contracts this module implements.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        PendingApprovals::class => ApprovalQueue::class,
        MembershipRoles::class => MembershipRoleDirectory::class,
        MembershipScopes::class => MembershipScopeDirectory::class,
        AccessControl::class => AccessContext::class,
        AuditTrail::class => AuditLogger::class,
        ClientSecurityHistory::class => AccessHistory::class,
        Approvals::class => ApprovalDirectory::class,
        ProcurementApprovals::class => ProcurementApprovalDirectory::class,
        OrganizationUnits::class => OrganizationUnitDirectory::class,
        ReviewScopeDirectory::class => OrganizationReviewScopeDirectory::class,
        OrganizationLocations::class => LocationDirectory::class,
        ApprovalDecisions::class => ApprovalDecisionDesk::class,
        MemberDirectory::class => ProfileMemberDirectory::class,
        OrganizationContactDetails::class => ContactDetailsDirectory::class,
        OrganizationProvisioning::class => OrganizationProvisioner::class,
        LegalEntities::class => LegalEntityDirectory::class,
        AccountingYears::class => DatabaseAccountingYears::class,
        CompanyReportingYears::class => DatabaseCompanyReportingYears::class,
    ];

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Organization::class, OrganizationAccessPolicy::class);

        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('org.member', ResolveOrganizationMembership::class);
    }
}
