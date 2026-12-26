<?php

namespace Modules\Sales\Http\Controllers;

use App\Contracts\Documents\LetterDrafts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Sales\Actions\CaptureEnquiry;
use Modules\Sales\Actions\LeadWorkflow;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Services\ImportContactMatches;
use Modules\Sales\Services\SalesResourceAuthority;

/** The office pipeline's enquiry ("lead") operations. */
final class LeadController
{
    public const array SERVICES = ['identity', 'technology', 'environment', 'unsure'];

    public function __construct(
        private readonly LeadWorkflow $workflow,
        private readonly SalesResourceAuthority $salesAuthority,
    ) {}

    public function storeEnquiry(Request $request, Organization $organization, CaptureEnquiry $action): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.create']);
        $data = $this->validatedBrief($request);
        $actor = $this->actor($request);

        $enquiry = $action->handle($organization, $actor, [
            'site_id' => null,
            'contact_id' => null,
            'campaign_id' => $request->filled('campaign_id') ? $request->integer('campaign_id') : null,
            'sender' => $data['name'],
            'email' => $data['channel'] === 'email' ? $data['contact'] : null,
            'needs' => $data['objective'],
            'answers' => [],
            'organisation' => $data['organisation'],
            'phone' => $data['channel'] === 'email' ? null : $data['contact'],
            'channel' => $data['channel'],
            'owner_id' => $data['owner_id'],
            'next_action' => 'Confirm the requested work with the client',
            'follow_up_on' => now()->addDay()->toDateString(),
            'brief' => $data['brief'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enquiry added to pipeline']);

        return redirect()->to($this->back($request, $organization, 'e'.$enquiry->id));
    }

    public function updateBrief(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.update']);
        $data = $this->validatedBrief($request);
        $record = $this->workflow->resolve($organization, $lead);
        $operations = ['sales.pipeline.update'];
        if ($record instanceof Opportunity) {
            $operations = [...$operations, 'sales.contacts.view', 'sales.contacts.update', 'sales.accounts.view', 'sales.accounts.update'];
        }
        $this->salesAuthority->authorize($request, $organization, $operations);
        $this->salesAuthority->run($organization, $this->actor($request), $operations, fn (Membership $actor) => $this->workflow->updateBrief($organization, $actor, $record, $data));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contact and brief updated']);

        return back();
    }

    public function stage(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.move']);
        $request->validate(['stage' => ['required', 'string', 'in:New,Discovery,Proposal']]);
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.pipeline.move'], fn (Membership $actor) => $this->workflow->moveTo($organization, $actor, $this->workflow->resolve($organization, $lead), $request->string('stage')->toString()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enquiry moved to '.$request->string('stage')->toString()]);

        return back();
    }

    public function close(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.close']);
        $request->validate([
            'reason' => ['required', 'string', 'in:'.implode(',', array_keys(LeadWorkflow::CLOSURE_REASONS))],
            'note' => ['nullable', 'string', 'max:1200'],
        ]);
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.pipeline.close'], fn (Membership $actor) => $this->workflow->close($organization, $actor, $this->workflow->resolve($organization, $lead), $request->string('reason')->toString(), $request->filled('note') ? trim($request->string('note')->toString()) : null));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enquiry closed']);

        return back();
    }

    public function nextStep(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.update', 'sales.pipeline.move', 'sales.pipeline.follow_up']);
        $request->validate([
            'stage' => ['required', 'string', 'in:New,Discovery,Proposal'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'next_action' => ['nullable', 'string', 'max:220'],
            'follow_up' => ['nullable', 'date'],
        ]);
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.pipeline.update', 'sales.pipeline.move', 'sales.pipeline.follow_up'], fn (Membership $actor) => $this->workflow->saveNextStep(
            $organization,
            $actor,
            $this->workflow->resolve($organization, $lead),
            $request->string('stage')->toString(),
            $request->integer('owner_id'),
            $request->filled('next_action') ? trim($request->string('next_action')->toString()) : null,
            $request->filled('follow_up') ? $request->string('follow_up')->toString() : null,
        ));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Follow-up saved']);

        return back();
    }

    public function activity(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.log']);
        $request->validate([
            'kind' => ['required', 'string', 'in:Note,Call,Meeting,Email,WhatsApp'],
            'note' => ['required', 'string', 'max:1600'],
        ]);
        $kind = $request->string('kind')->toString();
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.pipeline.log'], fn (Membership $actor) => $this->workflow->log($organization, $actor, $this->workflow->resolve($organization, $lead), $kind, $kind.' · '.trim($request->string('note')->toString())));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Activity recorded']);

        return back();
    }

    public function bulk(Request $request, Organization $organization): RedirectResponse
    {
        $request->validate([
            'leads' => ['required', 'array', 'min:1', 'max:500'],
            'leads.*' => ['string', 'regex:/^[eo]\d+$/'],
            'action' => ['required', 'in:assign,schedule'],
        ]);
        $actor = $this->actor($request);
        $schedule = $request->string('action')->toString() === 'schedule';
        $operations = [$schedule ? 'sales.pipeline.follow_up' : 'sales.pipeline.update'];
        $this->salesAuthority->authorize($request, $organization, $operations);
        $tomorrow = now()->addDay()->toDateString();

        $this->salesAuthority->run($organization, $actor, $operations, function (Membership $actor) use ($request, $organization, $schedule, $tomorrow): void {
            /** @var array<int, string> $keys */
            $keys = $request->input('leads');
            foreach ($keys as $key) {
                $lead = $this->workflow->resolve($organization, $key);
                if ($lead instanceof Enquiry) {
                    if ($lead->status !== 'new') {
                        continue;
                    }
                    $lead->forceFill($schedule
                        ? ['follow_up_on' => $tomorrow, 'next_action' => $lead->next_action ?? 'Confirm scope and next steps']
                        : ['owner_id' => $actor->id])->save();
                } else {
                    $stage = strtolower((string) $lead->stage()->value('name'));
                    if (in_array($stage, ['won', 'lost'], true)) {
                        continue;
                    }
                    if ($schedule) {
                        $this->workflow->scheduleFollowUp($organization, $lead, $lead->owner_id, 'Confirm scope and next steps', $tomorrow);
                    } else {
                        $lead->forceFill(['owner_id' => $actor->id])->save();
                    }
                }
                $this->workflow->log($organization, $actor, $lead, 'Note', $schedule ? 'Follow-up scheduled for '.$tomorrow : 'Assigned to me');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $schedule ? 'Follow-ups scheduled for tomorrow' : 'Open enquiries assigned to you']);

        return back();
    }

    public function import(Request $request, Organization $organization, CaptureEnquiry $action): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.pipeline.create', 'sales.pipeline.import']);
        $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.name' => ['required', 'string', 'max:120'],
            'rows.*.organisation' => ['nullable', 'string', 'max:160'],
            'rows.*.contact' => ['required', 'string', 'max:254'],
            'rows.*.need' => ['required', 'string', 'max:2500'],
            'rows.*.source' => ['nullable', 'string', 'max:150'],
            'rows.*.deliverables' => ['nullable', 'string', 'max:2500'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'service' => ['required', 'in:'.implode(',', self::SERVICES)],
            'source' => ['nullable', 'string', 'max:120'],
            'follow_up' => ['required', 'date'],
        ]);
        $actor = $this->actor($request);
        /** @var array<int, array{name: string, organisation?: string|null, contact: string, need: string, source?: string|null, deliverables?: string|null}> $rows */
        $rows = $request->input('rows');
        $known = app(ImportContactMatches::class)->known($organization->id, array_map(static fn (array $row): string => trim($row['contact']), array_values($rows)));
        $count = $this->salesAuthority->run($organization, $actor, ['sales.pipeline.create', 'sales.pipeline.import'], function (Membership $actor) use ($rows, $known, $request, $organization, $action): int {
            $count = 0;
            foreach ($rows as $i => $row) {
                $contact = trim($row['contact']);
                $key = ImportContactMatches::key($contact);
                if (isset($known[$key])) {
                    throw ValidationException::withMessages(['rows.'.$i.'.contact' => 'Contact list changed. Review the import again.']);
                }
                $known[$key] = true;
                $isEmail = filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
                $source = $request->filled('source') ? trim($request->string('source')->toString()) : (trim((string) ($row['source'] ?? '')) ?: 'Imported list');
                $enquiry = $action->handle($organization, $actor, [
                    'site_id' => null,
                    'contact_id' => null,
                    'campaign_id' => null,
                    'sender' => trim($row['name']),
                    'email' => $isEmail ? $contact : null,
                    'needs' => trim($row['need']),
                    'answers' => [],
                    'organisation' => trim((string) ($row['organisation'] ?? '')) ?: null,
                    'phone' => $isEmail ? null : $contact,
                    'channel' => $isEmail ? 'email' : 'phone',
                    'owner_id' => $request->integer('owner_id'),
                    'next_action' => 'Confirm the need and decision maker',
                    'follow_up_on' => $request->string('follow_up')->toString(),
                    'brief' => [
                        'service' => $request->string('service')->toString(),
                        'goal' => 'unsure',
                        'timeframe' => 'flexible',
                        'budget' => '',
                        'source' => $source,
                        'deliverables' => self::lines((string) ($row['deliverables'] ?? '')),
                        'offers' => [],
                    ],
                ]);
                $this->workflow->log($organization, $actor, $enquiry, 'Note', 'Imported from '.$source.'. Confirm the scope before pricing.');
                $count++;
            }

            return $count;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.$count.' to the prospect pipeline']);

        return back();
    }

    public function storeProposal(Request $request, Organization $organization, string $lead): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, [], 'sales.proposals.view');
        $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'expires_on' => ['required', 'date'],
            'terms' => ['nullable', 'string', 'max:2500'],
            'share' => ['required', 'boolean'],
            'reference' => ['nullable', 'string', 'max:48'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.offer_id' => ['nullable', 'integer', 'min:1'],
            'lines.*.description' => ['required', 'string', 'max:250'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:100000000000'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $lines = [];
        /** @var array<int, array<string, mixed>> $raw */
        $raw = $request->input('lines');
        foreach ($raw as $row) {
            $lines[] = [
                'offer_id' => isset($row['offer_id']) && is_numeric($row['offer_id']) ? (int) $row['offer_id'] : null,
                'description' => is_string($row['description'] ?? null) ? $row['description'] : null,
                'quantity' => is_numeric($row['quantity'] ?? null) ? (string) $row['quantity'] : '1',
                'unit_price' => is_numeric($row['unit_price'] ?? null) ? (string) $row['unit_price'] : '0',
                'tax_rate' => is_numeric($row['tax_rate'] ?? null) ? (string) $row['tax_rate'] : '0',
            ];
        }
        $operations = $request->filled('reference') ? ['sales.proposals.update'] : ['sales.proposals.create', 'sales.pipeline.view'];
        if ($request->boolean('share')) {
            $operations[] = 'sales.proposals.share';
        }
        $this->salesAuthority->authorize($request, $organization, $operations, 'sales.proposals.view');
        $proposal = $this->salesAuthority->run($organization, $this->actor($request), $operations, fn (Membership $actor) => $this->workflow->saveProposal($organization, $actor, $this->workflow->resolve($organization, $lead), [
            'title' => trim($request->string('title')->toString()),
            'expires_on' => $request->string('expires_on')->toString(),
            'terms' => trim($request->string('terms')->toString()),
            'share' => $request->boolean('share'),
            'reference' => $request->filled('reference') ? $request->string('reference')->toString() : null,
            'lines' => $lines,
        ]), 'sales.proposals.view');
        Inertia::flash('toast', ['type' => 'success', 'message' => $request->boolean('share') ? 'Proposal shared for review' : 'Proposal saved']);

        return redirect()->to('/work/'.$organization->slug.'/sales?view=proposals&open=p'.$proposal->id);
    }

    public function shareProposal(Request $request, Organization $organization, Proposal $proposal): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.proposals.share'], 'sales.proposals.view');
        abort_unless($proposal->organization_id === $organization->id, 404);
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.proposals.share'], fn (Membership $actor) => $this->workflow->share($organization, $actor, $proposal), 'sales.proposals.view');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proposal shared for review']);

        return back();
    }

    public function declineProposal(Request $request, Organization $organization, Proposal $proposal): RedirectResponse
    {
        $this->salesAuthority->authorize($request, $organization, ['sales.proposals.decline'], 'sales.proposals.view');
        abort_unless($proposal->organization_id === $organization->id, 404);
        $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->salesAuthority->run($organization, $this->actor($request), ['sales.proposals.decline'], fn (Membership $actor) => $this->workflow->decline($organization, $actor, $proposal, $request->filled('reason') ? $request->string('reason')->toString() : null), 'sales.proposals.view');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Proposal declined']);

        return back();
    }

    /** Draft outreach or a branded proposal copy in the document studio. */
    public function draftDocument(Request $request, Organization $organization, LetterDrafts $drafts): RedirectResponse
    {
        $request->validate([
            'kind' => ['required', 'in:Email,Proposal,Letter'],
            'title' => ['required', 'string', 'max:250'],
            'body' => ['required', 'string', 'max:20000'],
        ]);
        $kind = $request->string('kind')->toString();
        $resource = $kind === 'Proposal' ? 'sales.proposals' : 'sales.pipeline';
        $operations = [$resource.'.draft', 'documents.entries.view', 'documents.entries.create'];
        $this->salesAuthority->authorize($request, $organization, $operations, $resource.'.view');
        $this->salesAuthority->run($organization, $this->actor($request), $operations, fn (Membership $actor) => $drafts->draft($organization, $actor, $kind, $request->string('title')->toString(), $request->string('body')->toString()), $resource.'.view');
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft created in the document studio']);

        return redirect()->to('/work/'.$organization->slug.'/documents');
    }

    /** @return array{name: string, organisation: string|null, channel: string, contact: string, objective: string, owner_id: int, brief: array<string, mixed>} */
    private function validatedBrief(Request $request): array
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'organisation' => ['nullable', 'string', 'max:150'],
            'preferred' => ['required', 'in:email,phone,whatsapp'],
            'contact' => ['required', 'string', 'max:254', $request->input('preferred') === 'email' ? 'email' : 'regex:/^\+?[\d ().-]+$/'],
            'service' => ['required', 'in:'.implode(',', self::SERVICES)],
            'goal' => ['required', 'in:launch,upgrade,unsure'],
            'objective' => ['required', 'string', 'max:2500'],
            'deliverables' => ['nullable', 'string', 'max:2200'],
            'catalogue' => ['nullable', 'array', 'max:50'],
            'catalogue.*' => ['integer', 'min:1'],
            'budget' => ['nullable', 'string', 'max:120'],
            'timeframe' => ['required', 'in:soon,quarter,later,flexible'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'source' => ['required', 'string', 'max:150'],
            'campaign_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $channel = $request->string('preferred')->toString();
        $contact = trim($request->string('contact')->toString());
        if ($channel !== 'email' && preg_match('/^\d{7,15}$/', (string) preg_replace('/\D/', '', $contact)) !== 1) {
            throw ValidationException::withMessages(['contact' => 'Enter between 7 and 15 digits.']);
        }
        /** @var array<int, int|string> $catalogue */
        $catalogue = $request->input('catalogue', []);

        return [
            'name' => trim($request->string('name')->toString()),
            'organisation' => $request->filled('organisation') ? trim($request->string('organisation')->toString()) : null,
            'channel' => $channel,
            'contact' => $contact,
            'objective' => trim($request->string('objective')->toString()),
            'owner_id' => $request->integer('owner_id'),
            'brief' => [
                'service' => $request->string('service')->toString(),
                'goal' => $request->string('goal')->toString(),
                'budget' => trim($request->string('budget')->toString()),
                'timeframe' => $request->string('timeframe')->toString(),
                'source' => trim($request->string('source')->toString()),
                'deliverables' => self::lines($request->string('deliverables')->toString()),
                'offers' => array_values(array_map('intval', $catalogue)),
            ],
        ];
    }

    /** @return list<string> */
    private static function lines(string $text): array
    {
        $items = preg_split('/\n|\|/', $text) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items), static fn (string $s): bool => $s !== '')));
    }

    private function back(Request $request, Organization $organization, string $lead): string
    {
        $view = $request->input('view') === 'contacts' ? 'view=contacts&' : '';

        return '/work/'.$organization->slug.'/sales?'.$view.'open='.$lead;
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }
}
