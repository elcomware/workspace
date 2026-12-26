<?php

namespace Modules\Documents\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Access\MembershipRoles;
use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Template;

/**
 * Props of the document studio: team letterheads and templates, the member's
 * saved correspondence with its six latest versions, and the records that can
 * be inserted into a draft.
 */
final class DocumentsDashboardData
{
    private const int STUDIO_HISTORY_LIMIT = 6;

    public const FORMATS = ['Letter', 'Email', 'Report', 'Publication', 'Proposal', 'Offer letter', 'Contract', 'Payslip'];

    public function __construct(
        private readonly AccessControl $access,
        private readonly MemberDirectory $members,
        private readonly MembershipRoles $roles,
        private readonly OrganizationContactDetails $contact,
        private readonly Approvals $approvals,
        private readonly MergeRecords $merge,
    ) {}

    /** @return array<string, mixed> */
    public function forOrganization(Organization $organization, Membership $membership): array
    {
        $permissions = $this->access->effectivePermissionCodes($membership);
        $can = fn (string $permission): bool => $this->access->allowsPermissionCodes($permissions, $permission);
        $seesAll = $can('documents.entries.view_all');
        $names = $this->members->displayNames($organization->id);

        $brands = $can('documents.brands.view') ? BrandProfile::query()
            ->where('organization_id', $organization->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get() : collect();

        // Rank IDs only in the database; do not hydrate historical layouts and bodies.
        $ranked = DB::table('templates')
            ->where('organization_id', $organization->id)
            ->select('id')
            ->selectRaw('row_number() over (partition by name order by revision desc, id desc) as template_rank');
        $currentIds = DB::query()->fromSub($ranked, 'ranked_templates')
            ->select('id')
            ->where('template_rank', 1);

        $templates = $can('documents.templates.view') ? Template::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', $currentIds)
            ->orderByDesc('revision')
            ->orderByDesc('id')
            ->get()
            // Preserve the existing PHP grouping for names like "010" and "10",
            // and the revision/ID order used to break equal update dates.
            ->unique('name')
            ->sortByDesc('updated_at')
            ->values() : collect();

        // Saved correspondence is private to its author and the organisation's administrators.
        $documents = Document::query()
            ->where('organization_id', $organization->id)
            ->when(! $seesAll, fn ($q) => $q->where('owner_id', $membership->id))
            // Keep the Studio history window on the eager query, per document.
            // The separate DocumentLibrary contract still reads any authorized version.
            ->with(['versions' => static fn (HasMany $versions) => $versions->limit(self::STUDIO_HISTORY_LIMIT)])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        $approvalIds = [];
        foreach ($documents as $d) {
            $latest = $d->versions->first();
            if ($latest !== null && $latest->approval_id !== null) {
                $approvalIds[] = $latest->approval_id;
            }
        }
        $approvalStatus = $this->approvals->statuses($organization->id, $approvalIds);

        $contact = $this->contact->published($organization->id);
        $user = $membership->user;
        $media = app(MediaSpaces::class);
        // The document query already established visibility. Reuse each
        // project's scoped resolution only inside this response.
        $spacesByProject = [];

        return [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'me' => [
                'id' => $membership->id,
                'name' => $names[$membership->id] ?? $user->name,
                'role' => $this->roles->primaryRoleTitle($membership->user_id, $organization->id) ?? '',
            ],
            'contact' => [
                'officialStationery' => $organization->slug === config('app.public_site_organization', 'elcomware-studio'),
                'organisation' => $contact !== null && $contact->organisation !== '' ? $contact->organisation : $organization->name,
                'address' => $contact->address ?? '',
                'email' => $contact->email ?? '',
                'phone' => $contact->phone ?? '',
            ],
            'brands' => $brands->map(static fn (BrandProfile $b): array => [
                ...self::brand($b),
                // Older stationery profiles predate the required organisation field.
                'organisation' => trim($b->organisation) !== '' ? $b->organisation : $organization->name,
            ])->values()->all(),
            'templates' => $templates->map(static fn (Template $t): array => [
                'id' => 't'.$t->id,
                'name' => $t->name,
                'kind' => self::format($t->kind),
                'title' => is_string($t->body['title'] ?? null) ? $t->body['title'] : (is_string($t->body['heading'] ?? null) ? $t->body['heading'] : ''),
                // Preserve legacy starter wording rather than displaying empty pages.
                'body' => is_string($t->body['text'] ?? null) ? $t->body['text'] : (is_string($t->body['salutation'] ?? null) ? $t->body['salutation'] : ''),
                'closing' => is_string($t->body['closing'] ?? null) ? $t->body['closing'] : '',
                'brandId' => $t->brand_id !== null ? 'b'.$t->brand_id : (is_string($t->layout['brand'] ?? null) ? $t->layout['brand'] : 'classic'),
                'revision' => $t->revision,
            ])->values()->all(),
            'records' => $documents->map(function (Document $d) use ($names, $approvalStatus, $media, &$spacesByProject): array {
                $latest = $d->versions->first();
                $approved = $latest !== null && $latest->approval_id !== null && ($approvalStatus[$latest->approval_id] ?? null) === 'approved';

                $space = $spacesByProject[$d->project_id ?? 0] ??= $media->documentSpace($d->organization_id, $d->project_id);

                return [
                    'id' => (string) $d->id,
                    'internalReference' => $d->internal_reference,
                    'mediaSpace' => $space,
                    'owner' => $d->owner_id,
                    'ownerName' => $names[$d->owner_id] ?? 'Former member',
                    'status' => match (true) {
                        $d->status === 'archived' => 'Archived',
                        $d->status === 'final' || $approved => 'Approved',
                        $d->status === 'review' => 'Ready',
                        default => 'Draft',
                    },
                    'revisions' => $d->versions->map(fn (DocumentVersion $v): array => [
                        'number' => $v->revision,
                        'at' => $v->created_at->toIso8601String(),
                        'by' => $names[$v->editor_id] ?? 'Former member',
                        'draft' => self::draft($d, $v),
                    ])->values()->all(),
                ];
            })->values()->all(),
            'mergeGroups' => $this->merge->groups($organization->id, $can('sales.accounts.view') && $can('sales.contacts.view'), $can('sales.proposals.view'), $can('delivery.manage'), $can('people.manage')),
            'stats' => [
                'brands' => $brands->count(),
                'templates' => $templates->count(),
                'documents' => $documents->count(),
                'versions' => DocumentVersion::query()->where('organization_id', $organization->id)
                    ->when(! $seesAll, fn ($query) => $query->whereIn('document_id', Document::query()->where('organization_id', $organization->id)->where('owner_id', $membership->id)->select('id')))
                    ->count(),
            ],
            'brandOperations' => [
                'create' => $can('documents.brands.create'),
                'update' => $can('documents.brands.update'),
            ],
            'templateOperations' => [
                'create' => $can('documents.templates.create'),
                'update' => $can('documents.templates.update'),
            ],
            'entryOperations' => [
                'create' => $can('documents.entries.create'),
                'update' => $can('documents.entries.update'),
                'review' => $can('documents.entries.review'),
                'finalize' => $can('documents.entries.finalize'),
                'archive' => $can('documents.entries.archive'),
                'export' => $can('documents.entries.export'),
            ],
            'canViewBrands' => $can('documents.brands.view'),
            'canViewTemplates' => $can('documents.templates.view'),
        ];
    }

    /** @return array<string, mixed> */
    public static function brand(BrandProfile $b): array
    {
        return [
            'id' => 'b'.$b->id,
            'name' => $b->name,
            'organisation' => $b->organisation,
            'address' => $b->address,
            'contact' => $b->contact,
            'footer' => $b->footer,
            'ink' => is_string($b->colors['primary'] ?? null) ? $b->colors['primary'] : '#202932',
            'accent' => is_string($b->colors['accent'] ?? null) ? $b->colors['accent'] : '#ac7b32',
            'typeface' => in_array($b->typography['body'] ?? null, ['Georgia', 'Arial', 'Cambria'], true) ? $b->typography['body'] : 'Georgia',
            'layout' => in_array($b->layout, ['Classic', 'Band', 'Editorial'], true) ? $b->layout : 'Classic',
            'logoMedia' => $b->getAttribute('logo_media'), 'logo' => $b->logo,
            'uses' => array_values(array_intersect($b->uses ?? [], self::FORMATS)),
        ];
    }

    /** Older documents stored a lowercase kind ("letter", "job_offer"). */
    public static function format(string $kind): string
    {
        if (in_array($kind, self::FORMATS, true)) {
            return $kind;
        }

        return match (strtolower($kind)) {
            'job_offer', 'offer', 'offer letter' => 'Offer letter',
            'email' => 'Email',
            'report' => 'Report',
            'publication' => 'Publication',
            'proposal' => 'Proposal',
            'contract' => 'Contract',
            'payslip' => 'Payslip',
            default => 'Letter',
        };
    }

    /**
     * The saved draft; versions written before the studio stored only a body.
     *
     * @return array<string, mixed>
     */
    private static function draft(Document $d, DocumentVersion $v): array
    {
        $c = $v->content;
        $text = static fn (string $key, string $fallback = ''): string => is_string($c[$key] ?? null) ? $c[$key] : $fallback;
        $brand = is_array($c['brand'] ?? null) ? $c['brand'] : null;
        if ($brand !== null) {
            // Nullable form fields can be persisted as null by the request
            // middleware. The proof and its exports consume optional text.
            foreach (['address', 'contact', 'footer', 'logo'] as $key) {
                $brand[$key] = is_string($brand[$key] ?? null) ? $brand[$key] : '';
            }
        }

        return [
            'attachments' => $c['attachments'] ?? [], 'kind' => self::format($text('kind', $d->kind)),
            'imported' => (bool) ($c['imported'] ?? false),
            'title' => $text('title', $d->title),
            'body' => $text('body'),
            'recipient' => $text('recipient'),
            'email' => $text('email'),
            'date' => $text('date', $v->created_at->toDateString()),
            'reference' => $text('reference'),
            'signer' => $text('signer'),
            'role' => $text('role'),
            'closing' => $text('closing'),
            'brand' => $brand,
        ];
    }
}
