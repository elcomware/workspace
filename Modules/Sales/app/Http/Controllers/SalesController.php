<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Access\RequestPermissionSnapshot;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Sales\Actions\AcceptProposalAndSignContract;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Actions\CompleteFollowUp;
use Modules\Sales\Actions\ConvertEnquiryToOpportunity;
use Modules\Sales\Actions\CreateAccount;
use Modules\Sales\Actions\CreateContact;
use Modules\Sales\Actions\CreateFollowUp;
use Modules\Sales\Actions\CreateProposal;
use Modules\Sales\Actions\MoveOpportunityStage;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Services\SalesDashboardData;
use Modules\Sales\Services\SalesResourceAuthority;

final class SalesController
{
    public function __construct(private readonly AccessControl $access, private readonly RequestPermissionSnapshot $permissions, private readonly SalesResourceAuthority $salesAuthority) {}

    public function index(Request $request, Organization $organization, SalesDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $membership);
        $view = $request->query('view');
        $required = match ($view) {
            'contacts' => 'sales.contacts.view',
            'proposals' => 'sales.proposals.view',
            default => 'sales.pipeline.view',
        };
        abort_unless($this->access->allowsPermissionCodes($codes, $required), 403);
        if ($view === 'contacts' && preg_match('/^[eo][0-9]+$/D', $request->string('open')->toString()) === 1) {
            abort_unless($this->access->allowsPermissionCodes($codes, 'sales.pipeline.view'), 403);
        }
        if ($view === 'proposals' && preg_match('/^[eo][0-9]+$/D', $request->string('open')->toString()) === 1) {
            abort_unless($this->access->allowsPermissionCodes($codes, 'sales.pipeline.view') && $this->access->allowsPermissionCodes($codes, 'sales.proposals.create'), 403);
        }

        return Inertia::render('sales/index', $data->forOrganization($organization, $membership, $codes));
    }

    public function storeAccount(Request $request, Organization $organization, CreateAccount $action): RedirectResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.accounts.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.accounts.create'), 403);

        $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'kind' => ['required', 'string', 'max:32'],
            'status' => ['required', 'string', 'max:32'],
            'website' => ['nullable', 'string', 'max:512'],
            'country' => ['nullable', 'string', 'size:2'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $account = $action->handle($organization, $actor, [
            'name' => $request->string('name')->toString(),
            'kind' => $request->string('kind')->toString(),
            'status' => $request->string('status')->toString(),
            'website' => $request->filled('website') ? $request->string('website')->toString() : null,
            'country' => $request->filled('country') ? $request->string('country')->toString() : null,
            'owner_id' => $request->filled('owner_id') ? $request->integer('owner_id') : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Account created.']);
        Inertia::flash('createdAccount', ['id' => $account->id, 'name' => $account->name, 'kind' => $account->kind, 'status' => $account->status, 'short_code' => $account->short_code]);

        return back();
    }

    public function storeContact(Request $request, Organization $organization, CreateContact $action): RedirectResponse
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $codes = $this->permissions->codes($request, $organization, $actor);
        abort_unless($this->access->allowsPermissionCodes($codes, 'sales.contacts.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.accounts.view')
            && $this->access->allowsPermissionCodes($codes, 'sales.contacts.create'), 403);

        $request->validate([
            'account_id' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:32'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'consented' => ['sometimes', 'boolean'],
        ]);

        $contact = $action->handle($organization, $actor, [
            'account_id' => $request->integer('account_id'),
            'name' => $request->string('name')->toString(),
            'email' => $request->filled('email') ? $request->string('email')->toString() : null,
            'phone' => $request->filled('phone') ? $request->string('phone')->toString() : null,
            'job_title' => $request->filled('job_title') ? $request->string('job_title')->toString() : null,
            'consented' => $request->boolean('consented'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contact added.']);
        Inertia::flash('createdContactId', $contact->id);

        return back();
    }

    public function storeEnquiry(Request $request, Organization $organization, CaptureEnquiry $action): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.create']);

        $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'contact_id' => ['nullable', 'integer', 'min:1'],
            'campaign_id' => ['nullable', 'integer', 'min:1'],
            'sender' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:254'],
            'needs' => ['required', 'string', 'max:10000'],
            'answers' => ['nullable', 'array', 'max:50'],
            'answers.*.question_id' => ['required_with:answers', 'integer', 'min:1'],
            'answers.*.response' => ['present'],
        ]);

        /** @var array<int, array{question_id: int, response: mixed}> $answers */
        $answers = [];
        $rawAnswers = $request->input('answers', []);
        if (is_array($rawAnswers)) {
            foreach ($rawAnswers as $row) {
                if (! is_array($row) || ! isset($row['question_id']) || ! is_numeric($row['question_id'])) {
                    continue;
                }
                $answers[] = [
                    'question_id' => (int) $row['question_id'],
                    'response' => $row['response'] ?? null,
                ];
            }
        }

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'site_id' => $request->filled('site_id') ? $request->integer('site_id') : null,
            'contact_id' => $request->filled('contact_id') ? $request->integer('contact_id') : null,
            'campaign_id' => $request->filled('campaign_id') ? $request->integer('campaign_id') : null,
            'sender' => $request->string('sender')->toString(),
            'email' => $request->string('email')->toString(),
            'needs' => $request->string('needs')->toString(),
            'answers' => $answers,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enquiry logged.']);

        return back();
    }

    public function convertEnquiry(
        Request $request,
        Organization $organization,
        Enquiry $enquiry,
        ConvertEnquiryToOpportunity $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.move']);
        abort_unless($enquiry->organization_id === $organization->id, 404);

        $request->validate([
            'account_id' => ['nullable', 'integer', 'min:1'],
            'account_name' => ['nullable', 'string', 'max:180'],
            'stage_id' => ['nullable', 'integer', 'min:1'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['nullable', 'string', 'max:180'],
            'outputs' => ['nullable', 'string', 'max:5000'],
            'forecast' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'expected_close' => ['nullable', 'date'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $operations = ['sales.pipeline.move'];
        if ($request->filled('account_id')) {
            $operations[] = 'sales.accounts.view';
        } elseif ($request->filled('account_name')) {
            $operations = [...$operations, 'sales.accounts.view', 'sales.accounts.create'];
        }
        $this->salesAuthority->authorize($request, $organization, $operations);
        if ($request->filled('stage_id')) {
            $stage = PipelineStage::where('organization_id', $organization->id)->findOrFail($request->integer('stage_id'));
            abort_unless(in_array(strtolower($stage->name), ['new', 'discovery', 'proposal'], true), 422);
        }
        $this->salesAuthority->run($organization, $actor, $operations, fn (Membership $actor) => $action->handle($organization, $actor, $enquiry, [
            'account_id' => $request->filled('account_id') ? $request->integer('account_id') : null,
            'account_name' => $request->filled('account_name') ? $request->string('account_name')->toString() : null,
            'stage_id' => $request->filled('stage_id') ? $request->integer('stage_id') : null,
            'owner_id' => $request->filled('owner_id') ? $request->integer('owner_id') : null,
            'title' => $request->filled('title') ? $request->string('title')->toString() : null,
            'outputs' => $request->filled('outputs') ? $request->string('outputs')->toString() : null,
            'forecast' => $request->filled('forecast') ? $request->string('forecast')->toString() : '0',
            'currency' => $request->filled('currency') ? $request->string('currency')->toString() : null,
            'expected_close' => $request->filled('expected_close') ? $request->string('expected_close')->toString() : null,
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enquiry converted to opportunity.']);

        return back();
    }

    public function moveStage(
        Request $request,
        Organization $organization,
        Opportunity $opportunity,
        MoveOpportunityStage $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.move']);
        abort_unless($opportunity->organization_id === $organization->id, 404);

        $request->validate([
            'stage_id' => ['required', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $this->salesAuthority->run($organization, $actor, ['sales.pipeline.move'], function (Membership $actor) use ($organization, $opportunity, $request, $action): void {
            $stage = PipelineStage::where('organization_id', $organization->id)->findOrFail($request->integer('stage_id'));
            $record = Opportunity::where('organization_id', $organization->id)->whereKey($opportunity->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array(strtolower($stage->name), ['new', 'discovery', 'proposal'], true), 422);
            abort_if(strtolower((string) $record->stage()->value('name')) === 'won', 422);
            $action->handle($organization, $actor, $record, $stage->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opportunity stage updated.']);

        return back();
    }

    public function storeFollowUp(
        Request $request,
        Organization $organization,
        Opportunity $opportunity,
        CreateFollowUp $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.follow_up']);
        abort_unless($opportunity->organization_id === $organization->id, 404);

        $request->validate([
            'assigned_to' => ['required', 'integer', 'min:1'],
            'due_at' => ['required', 'date'],
            'subject' => ['required', 'string', 'max:180'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $this->salesAuthority->run($organization, $actor, ['sales.pipeline.follow_up'], fn (Membership $actor) => $action->handle($organization, $actor, $opportunity, [
            'assigned_to' => $request->integer('assigned_to'),
            'due_at' => $request->string('due_at')->toString(),
            'subject' => $request->string('subject')->toString(),
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Follow-up scheduled.']);

        return back();
    }

    public function completeFollowUp(
        Request $request,
        Organization $organization,
        FollowUp $followUp,
        CompleteFollowUp $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.follow_up']);
        abort_unless($followUp->organization_id === $organization->id, 404);

        $request->validate([
            'outcome' => ['nullable', 'string', 'max:5000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $this->salesAuthority->run($organization, $actor, ['sales.pipeline.follow_up'], fn (Membership $actor) => $action->handle(
            $organization,
            $actor,
            $followUp,
            $request->filled('outcome') ? $request->string('outcome')->toString() : null,
        ));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Follow-up completed.']);

        return back();
    }

    public function storeProposal(
        Request $request,
        Organization $organization,
        Opportunity $opportunity,
        CreateProposal $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, [], 'sales.proposals.view');
        abort_unless($opportunity->organization_id === $organization->id, 404);

        $request->validate([
            'reference' => ['nullable', 'string', 'max:48'],
            'currency' => ['required', 'string', 'size:3'],
            'status' => ['required', 'string', 'in:draft,sent'],
            'expires_on' => ['required', 'date'],
            'terms' => ['required', 'string', 'max:10000'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.offer_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.description' => ['nullable', 'string', 'max:2000'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
            'lines.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        /** @var array<int, array{offer_id: int|null, description: string|null, quantity: string|float|int, unit_price: string|float|int|null, tax_rate: string|float|int}> $lines */
        $lines = [];
        $rawLines = $request->input('lines', []);
        if (is_array($rawLines)) {
            foreach ($rawLines as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $lines[] = [
                    'offer_id' => isset($row['offer_id']) && is_numeric($row['offer_id']) ? (int) $row['offer_id'] : null,
                    'description' => isset($row['description']) && is_string($row['description']) ? $row['description'] : null,
                    'quantity' => isset($row['quantity']) && is_numeric($row['quantity']) ? (string) $row['quantity'] : '1',
                    'unit_price' => isset($row['unit_price']) && is_numeric($row['unit_price']) ? (string) $row['unit_price'] : null,
                    'tax_rate' => isset($row['tax_rate']) && is_numeric($row['tax_rate']) ? (string) $row['tax_rate'] : '0',
                ];
            }
        }

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $operations = $request->filled('reference') ? ['sales.proposals.update'] : ['sales.proposals.create', 'sales.pipeline.view'];
        if ($request->string('status')->toString() === 'sent') {
            $operations[] = 'sales.proposals.share';
        }
        $this->salesAuthority->authorize($request, $organization, $operations, 'sales.proposals.view');
        $this->salesAuthority->run($organization, $actor, $operations, fn (Membership $actor) => $action->handle($organization, $actor, $opportunity, [
            'reference' => $request->string('reference')->toString(),
            'currency' => $request->string('currency')->toString(),
            'status' => $request->string('status')->toString(),
            'expires_on' => $request->string('expires_on')->toString(),
            'terms' => $request->string('terms')->toString(),
            'lines' => $lines,
        ], requireExistingReference: true), 'sales.proposals.view');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proposal saved.']);

        return back();
    }

    public function acceptProposal(
        Request $request,
        Organization $organization,
        Proposal $proposal,
        AcceptProposalAndSignContract $action,
    ): RedirectResponse {
        $this->salesAuthority->authorize($request, $organization, ['sales.proposals.accept'], 'sales.proposals.view');
        abort_unless($proposal->organization_id === $organization->id, 404);

        $request->validate([
            'entry_stage' => ['sometimes', 'required', 'in:Discover,Develop,Deploy'],
            'contract_reference' => ['nullable', 'string', 'max:60'],
            'starts' => ['required', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
            'agreement_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $this->salesAuthority->run($organization, $actor, ['sales.proposals.accept'], function (Membership $actor) use ($organization, $proposal, $request, $action): void {
            $action->handle($organization, $actor, $proposal, [
                'entry_stage' => $request->filled('entry_stage') ? $request->string('entry_stage')->toString() : null,
                'contract_reference' => null,
                'starts' => $request->string('starts')->toString(),
                'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
                'agreement_id' => $request->filled('agreement_id') ? $request->integer('agreement_id') : null,
            ]);
        }, 'sales.proposals.view');

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proposal accepted and contract signed.']);

        return back();
    }
}
