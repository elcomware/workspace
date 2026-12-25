<?php

namespace Modules\Publishing\Services\Contracts;

use App\Contracts\Publishing\BriefQuestion;
use App\Contracts\Publishing\ContentItem;
use App\Contracts\Publishing\SiteContent;
use App\Contracts\Publishing\SiteSummary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\Question;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\CmsEntries;

final class PublishingSiteContent implements SiteContent
{
    public function sites(int $organizationId): array
    {
        $sites = [];

        foreach (Site::query()->where('organization_id', $organizationId)->orderBy('name')->get(['id', 'name']) as $site) {
            $sites[] = new SiteSummary($site->id, $site->name);
        }

        return $sites;
    }

    public function questions(int $organizationId): array
    {
        $questions = [];

        foreach (Question::query()->where('organization_id', $organizationId)->orderBy('id')->get(['id', 'prompt', 'kind']) as $question) {
            $questions[] = new BriefQuestion($question->id, $question->prompt, $question->kind);
        }

        return $questions;
    }

    public function contentItems(int $organizationId): array
    {
        $pages = Page::query()->where('organization_id', $organizationId)->get();

        $versions = DB::table('page_versions')
            ->join('page_routes', function ($join): void {
                $join->on('page_routes.id', '=', 'page_versions.route_id')
                    ->on('page_routes.organization_id', '=', 'page_versions.organization_id');
            })
            ->join('locales', 'locales.id', '=', 'page_routes.locale_id')
            ->where('page_versions.organization_id', $organizationId)
            ->orderBy('page_versions.revision')
            ->get([
                'page_routes.page_id',
                'page_routes.path',
                'locales.tag as locale_tag',
                'page_versions.title',
                'page_versions.description',
                'page_versions.fields',
                'page_versions.status',
                'page_versions.updated_at',
            ])->groupBy('page_id');

        $items = [];
        foreach ($pages as $page) {
            $title = $page->internal_name;
            $published = false;
            $path = null;
            $updated = $page->updated_at;

            /** @var array<string, string> $latestTitles */
            $latestTitles = [];
            /** @var array<string, string> $latestSummaries */
            $latestSummaries = [];
            /** @var array<string, string> $latestBodies */
            $latestBodies = [];
            /** @var array<string, string> $liveTitles */
            $liveTitles = [];
            /** @var array<string, string> $liveSummaries */
            $liveSummaries = [];
            /** @var array<string, string> $liveBodies */
            $liveBodies = [];
            /** @var array<string, string> $liveImageKeys */
            $liveImageKeys = [];

            foreach ($versions->get($page->id, []) as $v) {
                $vTitle = (string) $v->title;
                if ($vTitle === CmsEntries::UNTITLED) {
                    $vTitle = '';
                }
                $vSummary = is_string($v->description) ? $v->description : '';
                $decodedFields = is_string($v->fields) ? json_decode($v->fields, true) : null;
                $vBody = is_array($decodedFields) && is_string($decodedFields['body'] ?? null)
                    ? $decodedFields['body']
                    : '';
                $lang = CmsEntries::langOf((string) $v->locale_tag);

                if ($vTitle !== '') {
                    $title = $vTitle;
                }
                if ($lang !== null) {
                    $latestTitles[$lang] = $vTitle;
                    $latestSummaries[$lang] = $vSummary;
                    $latestBodies[$lang] = $vBody;
                }

                $changed = Carbon::parse((string) $v->updated_at);
                if ($changed->greaterThan($updated)) {
                    $updated = $changed;
                }
                if ($v->status === 'published') {
                    $published = true;
                    $path = (string) $v->path;
                    if ($lang !== null) {
                        $liveTitles[$lang] = $vTitle;
                        $liveSummaries[$lang] = $vSummary;
                        $liveBodies[$lang] = $vBody;
                        $image = is_array($decodedFields) ? ($decodedFields['image'] ?? null) : null;
                        // Only published image slots; draft choices and arbitrary URLs never leave Publishing.
                        $liveImageKeys[$lang] = is_string($image) && preg_match('/^[a-z0-9][a-z0-9-]*$/', $image)
                            ? 'site.image.'.$image
                            : '';
                    }
                }
            }

            $localizedTitles = $published ? array_merge($latestTitles, $liveTitles) : $latestTitles;
            $localizedSummaries = $published ? array_merge($latestSummaries, $liveSummaries) : $latestSummaries;
            $localizedBodies = $published ? array_merge($latestBodies, $liveBodies) : $latestBodies;

            $items[] = new ContentItem(
                $page->id,
                $page->kind,
                $title,
                $published,
                $updated->toIso8601String(),
                $path,
                $localizedTitles,
                $localizedSummaries,
                $localizedBodies,
                $liveImageKeys,
            );
        }

        usort($items, static fn (ContentItem $a, ContentItem $b): int => strcmp($b->updatedAt, $a->updatedAt));

        return $items;
    }
}
