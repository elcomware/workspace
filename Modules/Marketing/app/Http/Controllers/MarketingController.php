<?php

namespace Modules\Marketing\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Documents\LetterDrafts;
use App\Contracts\Publishing\ContentItem;
use App\Contracts\Publishing\SiteContent;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Marketing\Actions\CreateCampaign;
use Modules\Marketing\Models\Campaign;
use Modules\Marketing\Services\MarketingDashboardData;

final class MarketingController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly SiteContent $siteContent,
        private readonly AuditTrail $audit,
    ) {}

    public function index(Request $request, Organization $organization, MarketingDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('marketing/index', $data->forOrganization($organization, $membership));
    }

    /**
     * Plan a campaign. The campaign planner sends name, article, channel and
     * target date; owner, budget and window fall back to the actor, zero and
     * the target date.
     */
    public function storeCampaign(Request $request, Organization $organization, CreateCampaign $action): RedirectResponse
    {
        $this->authorize($request, $organization);

        $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'channel' => ['required', 'string', 'max:32'],
            'article_id' => ['required_with:due', 'nullable', 'integer', 'min:1'],
            'due' => ['required_without:starts', 'nullable', 'date'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'budget' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'starts' => ['required_without:due', 'nullable', 'date'],
            'ends' => ['nullable', 'date', 'after_or_equal:starts'],
        ]);

        $actor = $this->actor($request);
        $articleId = $this->article($request, $organization);
        $action->handle($organization, $actor, [
            'name' => $request->string('name')->toString(),
            'channel' => $request->string('channel')->toString(),
            'owner_id' => $request->filled('owner_id') ? $request->integer('owner_id') : $actor->id,
            'budget' => $request->filled('budget') ? $request->string('budget')->toString() : '0',
            'currency' => $request->filled('currency') ? $request->string('currency')->toString() : $organization->currency,
            'starts' => $request->filled('starts') ? $request->string('starts')->toString() : $request->string('due')->toString(),
            'ends' => $request->filled('ends') ? $request->string('ends')->toString() : null,
            'article_id' => $articleId,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campaign plan saved')]);

        return back();
    }

    public function updateCampaign(Request $request, Organization $organization, Campaign $campaign): RedirectResponse
    {
        $this->authorize($request, $organization);
        abort_unless($campaign->organization_id === $organization->id, 404);

        $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'channel' => ['required', 'string', 'max:32'],
            'article_id' => ['required_with:due', 'nullable', 'integer', 'min:1'],
            'due' => ['required', 'date'],
            'version' => ['sometimes', 'string', 'size:64'],
        ]);

        if ($request->has('version') && $campaign->planVersion() !== $request->input('version')) {
            throw ValidationException::withMessages(['campaign' => __('This campaign changed. Reopen the latest plan before editing.')]);
        }
        if ($campaign->status === 'complete') {
            throw ValidationException::withMessages(['campaign' => __('Reopen a completed campaign before editing it.')]);
        }

        $due = Carbon::parse($request->string('due')->toString())->toDateString();
        $campaign->forceFill([
            'name' => trim($request->string('name')->toString()),
            'channel' => trim($request->string('channel')->toString()),
            'article_id' => $this->article($request, $organization),
            'starts' => $due,
            'ends' => $campaign->ends !== null && $campaign->ends->toDateString() < $due ? $due : $campaign->ends,
            'status' => 'planned',
        ])->save();

        $this->audit->record($organization, $this->actor($request), 'marketing.campaign.updated', 'campaign', $campaign->id, ['name' => $campaign->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Campaign plan saved')]);

        return back();
    }

    public function campaignStatus(Request $request, Organization $organization, Campaign $campaign): RedirectResponse
    {
        $this->authorize($request, $organization);
        abort_unless($campaign->organization_id === $organization->id, 404);
        $request->validate(['status' => ['required', 'in:planned,ready,complete']]);

        $status = $request->string('status')->toString();
        $next = ['planned' => 'ready', 'ready' => 'complete', 'complete' => 'planned'];
        if (($next[$campaign->status] ?? null) !== $status) {
            throw ValidationException::withMessages(['status' => __('This campaign changed. Reopen the latest plan before editing.')]);
        }
        if ($status !== 'planned' && ! $this->isPublished($organization, $campaign->article_id)) {
            throw ValidationException::withMessages(['status' => __('Publish the article in the CMS before marking a campaign ready.')]);
        }
        $campaign->forceFill(['status' => $status])->save();

        $this->audit->record($organization, $this->actor($request), 'marketing.campaign.status_changed', 'campaign', $campaign->id, ['status' => $status]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $status === 'complete' ? __('Campaign marked complete') : __('Campaign status updated')]);

        return back();
    }

    public function enquiryLink(Request $request, Organization $organization, Campaign $campaign): JsonResponse
    {
        $this->authorize($request, $organization);
        abort_unless($campaign->organization_id === $organization->id, 404);
        $publicOrg = config('app.public_site_organization', 'elcomware-studio');
        abort_unless($organization->slug === $publicOrg, 404);
        $request->validate(['locale' => ['required', 'in:en,fr']]);

        $code = DB::transaction(function () use ($request, $organization, $campaign): string {
            $current = Campaign::query()->where('organization_id', $organization->id)->whereKey($campaign->id)->lockForUpdate()->firstOrFail();
            if (! $current->acceptsPublicEnquiries(now()->toDateString())) {
                throw ValidationException::withMessages(['campaign' => __('Only a ready campaign within its scheduled dates can have a public enquiry link.')]);
            }
            if ($current->public_enquiry_code !== null) {
                return $current->public_enquiry_code;
            }
            $code = (string) Str::uuid();
            $current->forceFill(['public_enquiry_code' => $code])->save();
            $this->audit->record($organization, $this->actor($request), 'marketing.campaign.enquiry_link_enabled', 'campaign', $current->id, []);

            return $code;
        });

        return response()->json(['path' => '/'.$request->string('locale')->toString().'/contact?campaign='.$code])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Mark the selected planned campaigns whose article is published as ready. */
    public function markReady(Request $request, Organization $organization): RedirectResponse
    {
        $this->authorize($request, $organization);
        $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer', 'min:1'],
        ]);

        $published = [];
        foreach ($this->siteContent->contentItems($organization->id) as $item) {
            if ($item->kind === 'article' && $item->published) {
                $published[] = $item->id;
            }
        }

        /** @var array<int, int|string> $ids */
        $ids = $request->input('ids');
        $count = Campaign::query()
            ->where('organization_id', $organization->id)
            ->whereIn('id', array_map('intval', $ids))
            ->where('status', 'planned')
            ->whereIn('article_id', $published)
            ->update(['status' => 'ready', 'updated_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans_choice('Marked :count campaign ready|Marked :count campaigns ready', $count)]);

        return back();
    }

    public function draft(Request $request, Organization $organization, Campaign $campaign, LetterDrafts $drafts): RedirectResponse
    {
        $this->authorize($request, $organization);
        abort_unless($campaign->organization_id === $organization->id, 404);
        foreach ($this->siteContent->contentItems($organization->id) as $item) {
            if ($item->kind !== 'article' || ! $item->published || $item->id !== $campaign->article_id) {
                continue;
            }
            $parts = [];
            $title = $item->titleFor('en');
            $summary = $item->summaryFor('en');
            $contentBody = $item->bodyFor('en');
            if ($title !== '') {
                $parts[] = $title;
            }
            if ($summary !== '') {
                $parts[] = $summary;
            }
            if ($contentBody !== '') {
                $parts[] = $contentBody;
            }
            if ($item->publicPath !== null) {
                $parts[] = url('/site/'.$organization->slug.'/en/'.ltrim($item->publicPath, '/'));
            }
            $body = implode("\n\n", $parts);
            $version = $drafts->draft($organization, $this->actor($request), strtolower($campaign->channel) === 'email' ? 'Email' : 'Publication', $campaign->name, $body);
            if ($version === 0) {
                throw ValidationException::withMessages(['campaign' => __('Document studio is unavailable.')]);
            }

            return redirect()->to('/work/'.$organization->slug.'/documents');
        }
        throw ValidationException::withMessages(['campaign' => __('Publish the article before creating branded copy.')]);
    }

    private function article(Request $request, Organization $organization): ?int
    {
        if (! $request->filled('article_id')) {
            return null;
        }
        $id = $request->integer('article_id');
        $known = array_map(static fn (ContentItem $c): int => $c->id, array_filter($this->siteContent->contentItems($organization->id), static fn (ContentItem $item): bool => $item->kind === 'article'));
        if (! in_array($id, $known, true)) {
            throw ValidationException::withMessages(['article_id' => __('Choose an article from this organisation.')]);
        }

        return $id;
    }

    private function isPublished(Organization $organization, ?int $articleId): bool
    {
        foreach ($this->siteContent->contentItems($organization->id) as $item) {
            if ($item->kind === 'article' && $item->id === $articleId) {
                return $item->published;
            }
        }

        return false;
    }

    private function authorize(Request $request, Organization $organization): void
    {
        $user = $request->user();
        abort_unless($user !== null && $this->access->hasPermission($user, $organization, 'marketing.manage'), 403);
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        return $actor;
    }
}
