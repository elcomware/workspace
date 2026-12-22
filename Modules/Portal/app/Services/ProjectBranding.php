<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\ProjectBrandImages;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class ProjectBranding
{
    public const array SLOTS = ['logo', 'cover'];

    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly MediaSelections $selections,
        private readonly ProjectBrandImages $images,
    ) {}

    /** @return array{revision: int, selected: array{logo: int|null, cover: int|null}} */
    public function settings(int $org, int $project): array
    {
        $row = DB::table('portal_project_branding')->where('organization_id', $org)->where('project_id', $project)->first();

        return [
            'revision' => isset($row->revision) ? (int) $row->revision : 0,
            'selected' => [
                'logo' => isset($row->logo_version_id) ? (int) $row->logo_version_id : null,
                'cover' => isset($row->cover_version_id) ? (int) $row->cover_version_id : null,
            ],
        ];
    }

    /** @return array<string, list<array{versionId: int, title: string}>> */
    public function choices(Membership $actor, int $project): array
    {
        return [
            'logo' => $this->images->choices($actor, $project, 'logo'),
            'cover' => $this->images->choices($actor, $project, 'cover'),
        ];
    }

    /** @param array<string, int|null> $new */
    public function save(Organization $organization, Membership $actor, int $project, array $new, int $revision): void
    {
        DB::transaction(function () use ($organization, $actor, $project, $new, $revision): void {
            $query = DB::table('portal_project_branding')->where('organization_id', $organization->id)->where('project_id', $project);
            DB::table('portal_project_branding')->insertOrIgnore(['organization_id' => $organization->id, 'project_id' => $project, 'created_at' => now(), 'updated_at' => now()]);
            $row = $query->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_unless($actor->organization_id === $organization->id, 403);
            // A request waiting for the branding lock may hold a preloaded User
            // whose email verification has since been reset.
            $user = $actor->user()->first();
            abort_unless($user !== null && $this->access->hasPermission($user, $organization, 'portal.manage'), 403);
            $actor->setRelation('user', $user);

            $current = $this->settings($organization->id, $project);
            if ($revision !== $current['revision']) {
                throw ValidationException::withMessages(['revision' => __('Branding changed. Reload the settings and try again.')]);
            }
            $old = $current['selected'];
            if ($new === $old) {
                return;
            }
            $events = [];
            foreach (self::SLOTS as $slot) {
                if ($new[$slot] === $old[$slot]) {
                    continue;
                }
                if ($new[$slot] !== null && ! $this->images->selectable($actor, $project, $slot, $new[$slot])) {
                    throw ValidationException::withMessages([$slot.'_version_id' => __('Choose a ready image from this project’s Branding folder.')]);
                }
                $events[$slot] = $new[$slot] === null ? 'cleared' : 'selected';
            }
            $query->update(['logo_version_id' => $new['logo'], 'cover_version_id' => $new['cover'], 'revision' => $revision + 1, 'updated_at' => now()]);
            $this->selections->sync($actor, 'project', $project, 'portal-brand', array_filter($new, static fn (?int $value): bool => $value !== null));
            $this->audit->record($organization, $actor, 'portal.project_branding.updated', 'project', $project, $events);
        });
    }

    /**
     * @param  callable(string): string  $url
     * @return array<string, string|null>
     */
    public function urls(int $org, int $project, callable $url, ?Membership $staff = null): array
    {
        $urls = [];
        foreach ($this->settings($org, $project)['selected'] as $slot => $version) {
            $urls[$slot] = $version !== null && $this->images->available($org, $project, $slot, $version, $staff) ? $url($slot) : null;
        }

        return $urls;
    }

    public function image(int $org, int $project, string $slot, ?Membership $staff = null): Response
    {
        $version = $this->settings($org, $project)['selected'][$slot] ?? null;
        $response = $version !== null ? $this->images->response($org, $project, $slot, $version, $staff) : null;
        abort_if($response === null, 404);

        return $response;
    }
}
