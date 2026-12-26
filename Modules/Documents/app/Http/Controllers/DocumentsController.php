<?php

namespace Modules\Documents\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Documents\Actions\ArchiveDocuments;
use Modules\Documents\Actions\CreateBrandProfile;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Actions\CreateTemplate;
use Modules\Documents\Actions\SaveDocumentVersion;
use Modules\Documents\Actions\SaveLetterhead;
use Modules\Documents\Actions\SaveStudioDraft;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Document;
use Modules\Documents\Services\DocumentAuthority;
use Modules\Documents\Services\DocumentsDashboardData;

final class DocumentsController
{
    public function __construct(private readonly AccessControl $access, private readonly DocumentAuthority $authority) {}

    public function index(Request $request, Organization $organization, DocumentsDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        abort_unless($this->access->hasPermission($request->user(), $organization, 'documents.entries.view'), 403);

        return Inertia::render('documents/index', [
            ...$data->forOrganization($organization, $membership),
            'incoming' => $this->incomingFromQuery($request),
        ]);
    }

    public function storeBrand(Request $request, Organization $organization, CreateBrandProfile $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'documents.manage'), 403);

        $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'footer' => ['required', 'string', 'max:2000'],
            'primary_color' => ['nullable', 'string', 'max:32'],
            'font_family' => ['nullable', 'string', 'max:64'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'name' => $request->string('name')->toString(),
            'logo_id' => null,
            'letterhead_id' => null,
            'footer' => $request->string('footer')->toString(),
            'colors' => ['primary' => $request->filled('primary_color') ? $request->string('primary_color')->toString() : '#1e293b'],
            'typography' => ['body' => $request->filled('font_family') ? $request->string('font_family')->toString() : 'Inter'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brand profile created.']);

        return back();
    }

    public function storeTemplate(Request $request, Organization $organization, CreateTemplate $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'documents.manage'), 403);

        $request->validate([
            'brand_id' => ['required', 'integer', 'min:1'],
            'kind' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:140'],
            'body_text' => ['nullable', 'string', 'max:20000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'brand_id' => $request->integer('brand_id'),
            'kind' => $request->string('kind')->toString(),
            'name' => $request->string('name')->toString(),
            'layout' => ['page' => 'A4'],
            'body' => ['text' => $request->filled('body_text') ? $request->string('body_text')->toString() : ''],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Template revision saved.']);

        return back();
    }

    public function storeDocument(Request $request, Organization $organization, CreateDocument $action): RedirectResponse
    {
        $actor = $this->authority->authorize($request, $organization, ['documents.entries.create']);

        $request->validate([
            'template_id' => ['nullable', 'integer', 'min:1'],
            'kind' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:220'],
            'body' => ['required', 'string', 'max:50000'],
        ]);

        $operations = ['documents.entries.create'];
        if ($request->filled('template_id')) {
            $operations[] = 'documents.templates.view';
        }
        $this->authority->run($organization, $actor, $operations, fn (Membership $actor) => $action->handle($organization, $actor, [
            'template_id' => $request->filled('template_id') ? $request->integer('template_id') : null,
            'project_id' => null,
            'account_id' => null,
            'kind' => $request->string('kind')->toString(),
            'title' => $request->string('title')->toString(),
            'content' => ['body' => $request->string('body')->toString()],
        ]));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Document created.']);

        return back();
    }

    public function storeVersion(Request $request, Organization $organization, Document $document, SaveDocumentVersion $action): RedirectResponse
    {
        abort_unless($document->organization_id === $organization->id, 404);

        $request->validate([
            'body' => ['required', 'string', 'max:50000'],
            'status' => ['nullable', 'string', 'in:draft,review,final,archived'],
        ]);

        $operations = ['documents.entries.update', ...$this->statusOperations($request->input('status'))];
        $actor = $this->authority->authorize($request, $organization, $operations);
        if ($document->owner_id !== $actor->id) {
            $operations[] = 'documents.entries.view_all';
        }
        $this->authority->run($organization, $actor, $operations, function (Membership $actor) use ($organization, $document, $request, $action) {
            $locked = Document::query()->where('organization_id', $organization->id)->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $this->lockTransition($organization, $actor, $locked, $request->input('status'));

            return $action->handle($organization, $actor, $locked, [
                'content' => ['body' => $request->string('body')->toString()],
                'output_id' => null,
                'status' => $request->filled('status') ? $request->string('status')->toString() : null,
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'New document revision saved.']);

        return back();
    }

    public function saveDraft(Request $request, Organization $organization, SaveStudioDraft $action, ?Document $document = null): RedirectResponse
    {
        $operations = [$document === null ? 'documents.entries.create' : 'documents.entries.update'];
        $actor = $this->authority->authorize($request, $organization, $operations);
        if ($document !== null) {
            abort_unless($document->organization_id === $organization->id, 404);
            if ($document->owner_id !== $actor->id) {
                $operations[] = 'documents.entries.view_all';
            }
        }

        $data = $request->validate([
            'ready' => ['required', 'boolean'],
            'base_revision' => [$document === null ? 'nullable' : 'required', 'integer', 'min:1'],
            'create_attempt' => $document === null ? ['required', 'uuid:4'] : ['prohibited'],
            'draft' => ['required', 'array'],
            'draft.kind' => ['required', Rule::in(DocumentsDashboardData::FORMATS)],
            'draft.title' => ['required', 'string', 'max:255'],
            'draft.body' => ['required', 'string', 'max:24000'],
            'draft.recipient' => ['nullable', 'string', 'max:500'],
            'draft.email' => ['nullable', 'email', 'max:255'],
            'draft.date' => ['required', 'date'],
            'draft.reference' => ['nullable', 'string', 'max:255'],
            'draft.signer' => ['nullable', 'string', 'max:255'],
            'draft.role' => ['nullable', 'string', 'max:255'],
            'draft.closing' => ['nullable', 'string', 'max:255'],
            'draft.imported' => ['sometimes', 'boolean'],
            'draft.brand' => ['required', 'array'],
            'draft.brand.id' => ['required', 'string', 'max:64'],
            'draft.brand.name' => ['required', 'string', 'max:140'],
            'draft.brand.organisation' => ['required', 'string', 'max:180'],
            'draft.brand.address' => ['nullable', 'string', 'max:500'],
            'draft.brand.contact' => ['nullable', 'string', 'max:500'],
            'draft.brand.footer' => ['nullable', 'string', 'max:500'],
            'draft.brand.tagline' => ['nullable', 'string', 'max:120', Rule::prohibitedIf($organization->slug !== config('app.public_site_organization', 'elcomware-studio'))],
            'draft.brand.ink' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'draft.brand.accent' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'draft.brand.typeface' => ['required', Rule::in(['Georgia', 'Arial', 'Cambria'])],
            'draft.brand.layout' => ['required', Rule::in(['Classic', 'Band', 'Editorial'])],
            'draft.attachments' => 'nullable|array|max:20', 'draft.attachments.*.id' => 'required|integer|min:1|distinct', 'draft.brand.logoMedia.id' => 'nullable|integer|min:1', 'draft.brand.logo' => ['nullable', 'string', 'max:50000', Rule::when(! $request->filled('draft.brand.logoMedia.id'), ['regex:~^(?:mark|data:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+)$~D'])],
        ]);

        /** @var array<string, mixed> $draft */
        $draft = $data['draft'];
        if ($data['ready']) {
            $operations[] = 'documents.entries.review';
        }
        $version = $this->authority->run($organization, $actor, $operations, function (Membership $actor) use ($organization, $document, $draft, $data, $action) {
            $locked = $document === null ? null : Document::query()->where('organization_id', $organization->id)->whereKey($document->id)->lockForUpdate()->firstOrFail();
            if ($locked !== null) {
                $this->lockTransition($organization, $actor, $locked, $data['ready'] ? 'review' : 'draft');
            }

            return $action->handle(
                $organization,
                $actor,
                $locked,
                $draft,
                (bool) $data['ready'],
                isset($data['base_revision']) ? (int) $data['base_revision'] : null,
                $document === null ? strtolower((string) $data['create_attempt']) : null,
            );
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $data['ready'] ? __('Document marked ready') : __('Document version saved'),
        ]);
        Inertia::flash('savedDocument', [
            'id' => (string) $version->document_id,
            'revision' => $version->revision,
        ]);

        return back();
    }

    public function archive(Request $request, Organization $organization, ArchiveDocuments $action): RedirectResponse
    {
        $operations = ['documents.entries.archive'];
        $actor = $this->authority->authorize($request, $organization, $operations);
        $seesAll = $this->seesAll($request, $organization);

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
            'archive' => ['required', 'boolean'],
        ]);

        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', $data['ids']));
        if ($seesAll) {
            $operations[] = 'documents.entries.view_all';
        }
        $this->authority->run($organization, $actor, $operations, fn (Membership $actor) => $action->handle(
            $organization,
            $actor,
            $ids,
            (bool) $data['archive'],
            static fn (Document $doc): bool => $doc->owner_id === $actor->id || $seesAll,
        ));

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $data['archive'] ? __('Documents archived') : __('Documents reopened'),
        ]);

        return back();
    }

    public function saveLetterhead(Request $request, Organization $organization, SaveLetterhead $action, ?BrandProfile $brand = null): RedirectResponse
    {
        $actor = $this->authorizeStudio($request, $organization);
        if ($brand !== null) {
            abort_unless($brand->organization_id === $organization->id, 404);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'organisation' => ['required', 'string', 'max:180'],
            'address' => ['nullable', 'string', 'max:500'],
            'contact' => ['nullable', 'string', 'max:500'],
            'footer' => ['nullable', 'string', 'max:500'],
            'ink' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'accent' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'typeface' => ['required', Rule::in(['Georgia', 'Arial', 'Cambria'])],
            'layout' => ['required', Rule::in(['Classic', 'Band', 'Editorial'])],
            'logoMedia.id' => 'nullable|integer|min:1', 'logo' => ['nullable', 'string', 'max:50000', Rule::when(! $request->filled('logoMedia.id'), ['regex:~^(?:mark|data:image/(?:png|jpeg|webp);base64,[A-Za-z0-9+/=]+)$~D'])],
            'uses' => ['nullable', 'array'],
            'uses.*' => ['string', Rule::in(DocumentsDashboardData::FORMATS)],
        ]);

        /** @var list<string> $uses */
        $uses = array_values(array_map(static fn (mixed $u): string => (string) $u, is_array($data['uses'] ?? null) ? $data['uses'] : []));

        $saved = $action->handle($organization, $actor, $brand, [
            'name' => (string) $data['name'],
            'organisation' => (string) $data['organisation'],
            'address' => (string) ($data['address'] ?? ''),
            'contact' => (string) ($data['contact'] ?? ''),
            'footer' => (string) ($data['footer'] ?? ''),
            'ink' => (string) $data['ink'],
            'accent' => (string) $data['accent'],
            'typeface' => (string) $data['typeface'],
            'layout' => (string) $data['layout'],
            'logoItem' => (int) ($data['logoMedia']['id'] ?? 0), 'logo' => (string) ($data['logo'] ?? ''),
            'uses' => $uses,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team letterhead saved')]);
        Inertia::flash('savedBrandId', 'b'.$saved->id);

        return back();
    }

    public function saveStudioTemplate(Request $request, Organization $organization, CreateTemplate $action): RedirectResponse
    {
        $actor = $this->authorizeStudio($request, $organization);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:140'],
            'kind' => ['required', Rule::in(DocumentsDashboardData::FORMATS)],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:24000'],
            'closing' => ['nullable', 'string', 'max:255'],
            'brand_id' => ['required', 'string', 'max:64'],
        ]);

        $rawBrand = (string) $data['brand_id'];
        $brandId = preg_match('/^b(\d+)$/', $rawBrand, $match) === 1 ? (int) $match[1] : null;
        $layout = $brandId !== null ? ['page' => 'A4'] : ['page' => 'A4', 'brand' => $rawBrand];

        $saved = $action->handle($organization, $actor, [
            'brand_id' => $brandId,
            'kind' => (string) $data['kind'],
            'name' => (string) $data['name'],
            'layout' => $layout,
            'body' => [
                'title' => (string) $data['title'],
                'text' => (string) $data['body'],
                'closing' => (string) ($data['closing'] ?? ''),
            ],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Team template saved')]);
        Inertia::flash('savedTemplateId', 't'.$saved->id);

        return back();
    }

    /**
     * Validated, length-capped, single-line-cleaned query handoff from Finance,
     * Reporting and Payroll (`/work/{org}/documents?title=…&kind=…&body=…`).
     * HTML escaping is performed safely on render via documentMarkup::escaped().
     *
     * @return array{kind: string, title: string, body: string, recipient: string, email: string, reference: string}|null
     */
    private function incomingFromQuery(Request $request): ?array
    {
        $title = $this->singleLine($request->query('title'), 255);
        $rawKind = $this->singleLine($request->query('kind'), 40);
        $rawBody = $request->query('body');
        $body = is_string($rawBody) ? mb_substr(str_replace("\0", '', $rawBody), 0, 24000) : '';

        if ($title === '' && $rawKind === '' && trim($body) === '') {
            return null;
        }

        $recipient = mb_substr($this->stripControls($request->query('recipient')), 0, 500);
        $candidateEmail = $this->singleLine($request->query('email'), 255);
        $email = $candidateEmail !== '' && filter_var($candidateEmail, FILTER_VALIDATE_EMAIL) !== false
            ? $candidateEmail
            : '';
        $reference = $this->singleLine($request->query('reference'), 255);

        return [
            'kind' => DocumentsDashboardData::format($rawKind !== '' ? $rawKind : 'letter'),
            'title' => $title,
            'body' => $body,
            'recipient' => $recipient,
            'email' => $email,
            'reference' => $reference,
        ];
    }

    private function singleLine(mixed $raw, int $max): string
    {
        if (! is_string($raw)) {
            return '';
        }
        $clean = preg_replace('/[\x00-\x1f\x7f]+/', ' ', $raw);

        return mb_substr(trim(is_string($clean) ? $clean : ''), 0, $max);
    }

    private function stripControls(mixed $raw): string
    {
        if (! is_string($raw)) {
            return '';
        }
        $clean = preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', '', $raw);

        return trim(is_string($clean) ? $clean : '');
    }

    /** @return list<string> */
    private function statusOperations(mixed $status): array
    {
        return match ($status) {
            'review' => ['documents.entries.review'],
            'final' => ['documents.entries.finalize'],
            'archived' => ['documents.entries.archive'],
            default => [],
        };
    }

    private function lockTransition(Organization $organization, Membership $actor, Document $document, mixed $status): void
    {
        if ($status === null || $status === $document->status) {
            return;
        }
        if ($document->status === 'archived') {
            $this->access->lockGlobalPermission($organization, $actor, 'documents.entries.archive');
        }
        if ($document->status === 'final') {
            $this->access->lockGlobalPermission($organization, $actor, 'documents.entries.finalize');
        }
    }

    private function authorizeStudio(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless(
            $user !== null && (
                $this->access->hasPermission($user, $organization, 'documents.manage')
                || $this->access->hasPermission($user, $organization, 'access.manage')
            ),
            403,
        );

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }

    private function seesAll(Request $request, Organization $organization): bool
    {
        $user = $request->user();

        return $user !== null && $this->access->hasPermission($user, $organization, 'documents.entries.view_all');
    }
}
