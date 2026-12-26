<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\ClientSecurityHistory;
use App\Contracts\Learning\ClientLearningAccessChanges;
use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Portal\Actions\RequestClientPasswordReset;
use Modules\Portal\Actions\RevokeClientProjectAccess;
use Modules\Portal\Queries\ClientAccountRegister;
use Modules\Portal\Queries\ClientDigitalPurchaseAccessRegister;
use Modules\Portal\Queries\ClientProjectAccessRegister;
use Modules\Portal\Services\ClientSecurityAuthority;
use Modules\Portal\Services\Commerce\ManageEntitlementRestrictions;

final class ClientAccountController
{
    public function index(Request $request, Organization $organization, ClientAccountRegister $register, ClientProjectAccessRegister $projects, ClientDigitalPurchaseAccessRegister $purchases): Response
    {
        Gate::authorize('viewClientAccounts', $organization);
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'source' => ['nullable', 'in:all,projects,purchases,learning'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'client' => ['nullable', 'integer', 'min:1'], 'detail' => ['nullable', 'in:account,projects,learning,purchases,security'], 'detail_page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        $detail = $data['detail'] ?? 'account';
        $canViewSecurity = Gate::allows('viewClientSecurity', $organization);
        if ($detail === 'security') {
            Gate::authorize('viewClientSecurity', $organization);
        }
        $canViewProjects = Gate::allows('viewClientProjects', $organization);
        if ($detail === 'projects') {
            Gate::authorize('viewClientProjects', $organization);
        }
        $canViewPurchases = Gate::allows('viewClientPurchases', $organization);
        if ($detail === 'purchases') {
            Gate::authorize('viewClientPurchases', $organization);
        }
        $hasLearning = app()->bound(ClientLearningAccessRecords::class);
        $canViewLearning = $hasLearning && Gate::allows('viewClientLearning', $organization);
        if ($detail === 'learning') {
            Gate::authorize('viewClientLearning', $organization);
            abort_unless($hasLearning, 404);
        }
        $records = $register->read($organization, trim((string) ($data['search'] ?? '')), $data['source'] ?? 'all', (int) ($data['page'] ?? 1), isset($data['client']) ? (int) $data['client'] : null);
        $selected = $records['selected'];
        $clientSecurity = null;
        if ($detail === 'security' && $selected !== null) {
            /** @var Membership $actor */
            $actor = $request->attributes->get('active_membership');
            $clientSecurity = [
                'canRequestReset' => $selected['emailVerified'] && Gate::allows('requestClientPasswordReset', $organization) && app(ClientSecurityAuthority::class)->external($organization, $actor, (int) $selected['id']),
                'history' => Gate::allows('viewAudit', $organization) ? app(ClientSecurityHistory::class)->clientSecurity($organization, (int) $selected['id'], (int) ($data['detail_page'] ?? 1)) : null,
            ];
        }
        $canChangePurchases = $canViewPurchases && $selected !== null && (int) $selected['id'] !== (int) $request->user()->id;
        $purchaseOperations = [
            'hold' => $canChangePurchases && Gate::allows('holdClientPurchases', $organization),
            'release' => $canChangePurchases && Gate::allows('releaseClientPurchases', $organization),
            'revoke' => $canChangePurchases && Gate::allows('revokeClientPurchases', $organization),
        ];
        $canChangeLearning = $canViewLearning && app()->bound(ClientLearningAccessChanges::class) && $selected !== null && (int) $selected['id'] !== (int) $request->user()->id;

        return Inertia::render('portal/client-accounts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            'register' => $records,
            'detail' => $detail,
            'canViewSecurity' => $canViewSecurity,
            'clientSecurity' => $clientSecurity,
            'canViewProjects' => $canViewProjects,
            'canViewPurchases' => $canViewPurchases,
            'purchaseOperations' => $purchaseOperations,
            'purchaseAccess' => $detail === 'purchases' && $selected !== null ? $purchases->read($organization, (int) $selected['id'], (int) ($data['detail_page'] ?? 1), $purchaseOperations['release']) : null,
            'canViewLearning' => $canViewLearning,
            'learningOperations' => [
                'suspend' => $canChangeLearning && Gate::allows('suspendClientLearning', $organization),
                'resume' => $canChangeLearning && Gate::allows('resumeClientLearning', $organization),
                'revoke' => $canChangeLearning && Gate::allows('revokeClientLearning', $organization),
            ],
            'learningAccess' => $detail === 'learning' && $selected !== null ? app(ClientLearningAccessRecords::class)->read($organization, (int) $selected['id'], (bool) $selected['emailVerified'], (int) ($data['detail_page'] ?? 1)) : null,
            'canRevokeProjects' => $canViewProjects && Gate::allows('revokeClientProjects', $organization),
            'projectAccess' => $detail === 'projects' && $selected !== null ? $projects->read($organization, (int) $selected['id'], (bool) $selected['emailVerified'], (int) ($data['detail_page'] ?? 1)) : null,
        ]);
    }

    public function passwordReset(Request $request, Organization $organization, int $client, RequestClientPasswordReset $action): RedirectResponse
    {
        Gate::authorize('viewClientAccounts', $organization);
        Gate::authorize('viewClientSecurity', $organization);
        Gate::authorize('requestClientPasswordReset', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500'], 'email' => ['prohibited'], 'password' => ['prohibited'], 'user_id' => ['prohibited']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $client, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password reset email requested.')]);

        return back();
    }

    public function changePurchase(Request $request, Organization $organization, int $client, int $grant, ManageEntitlementRestrictions $action): RedirectResponse
    {
        Gate::authorize('viewClientAccounts', $organization);
        Gate::authorize('viewClientPurchases', $organization);
        $data = $request->validate(['decision' => ['required', 'in:hold,release,revoke'], 'expected_revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:500'], 'hold_id' => ['nullable', 'required_if:decision,release', 'prohibited_unless:decision,release', 'integer', 'min:1']]);
        Gate::authorize($data['decision'].'ClientPurchases', $organization);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->changeForClient($organization, $actor, $client, $grant, (int) $data['expected_revision'], $data['decision'], isset($data['hold_id']) ? (int) $data['hold_id'] : null, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Digital purchase access updated.')]);

        return back();
    }

    public function changeLearning(Request $request, Organization $organization, int $client, int $grant): RedirectResponse
    {
        Gate::authorize('viewClientAccounts', $organization);
        Gate::authorize('viewClientLearning', $organization);
        $data = $request->validate(['decision' => ['required', 'in:suspend,resume,revoke'], 'expected_state' => ['required', 'in:active,suspended'], 'expected_revision' => ['required', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:500']]);
        Gate::authorize($data['decision'].'ClientLearning', $organization);
        abort_unless(app()->bound(ClientLearningAccessChanges::class), 404);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        app(ClientLearningAccessChanges::class)->changeForClient($organization, $actor, $client, $grant, $data['decision'], $data['expected_state'], (int) $data['expected_revision'], $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Learning access updated.')]);

        return back();
    }

    public function revokeProject(Request $request, Organization $organization, int $client, int $grant, RevokeClientProjectAccess $action): RedirectResponse
    {
        Gate::authorize('viewClientAccounts', $organization);
        Gate::authorize('viewClientProjects', $organization);
        Gate::authorize('revokeClientProjects', $organization);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $client, $grant, $data['reason']);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Portal access revoked.')]);

        return back();
    }
}
