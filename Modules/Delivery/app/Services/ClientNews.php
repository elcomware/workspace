<?php

namespace Modules\Delivery\Services;

use App\Contracts\Delivery\ClientProjects;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ClientNews
{
    /** @return list<array<string,mixed>> */
    public function feed(int $org, int $project, bool $staff = false): array
    {
        $names = DB::table('memberships as m')->join('users as u', 'm.user_id', '=', 'u.id')->where('m.organization_id', $org)->pluck('u.name', 'm.id');
        $versions = collect(app(ClientProjects::class)->sharedVersions($org, $project))->keyBy('id');
        $authors = DB::table('deliverable_versions')->whereIn('id', $versions->keys())->pluck('published_by', 'id');
        $news = [];
        foreach ($versions as $v) {
            $news[] = ['ref' => ['type' => 'file', 'id' => $v->id], 'title' => $v->title, 'kind' => 'Delivery', 'summary' => $v->description, 'files' => [(string) $v->id], 'at' => $v->created, 'by' => $names->get($authors->get($v->id)), 'state' => $v->status === 'Pending' ? 'Waiting for review' : $v->status];
        }
        foreach (DB::table('project_client_posts')->where('project_id', $project)->when(! $staff, fn ($q) => $q->where('publish_at', '<=', now()))->get() as $post) {
            $news[] = ['ref' => ['type' => 'post', 'id' => $post->id], 'title' => $post->title, 'kind' => 'Update', 'summary' => $post->summary, 'body' => $post->body, 'at' => $post->publish_at, 'by' => $names->get($post->author_id), 'files' => array_map('strval', array_values(array_intersect(json_decode($post->versions, true), $versions->keys()->all()))), 'state' => Carbon::parse($post->publish_at)->isFuture() ? 'Scheduled' : ($post->seen_at ? 'Seen' : 'Posted')];
        }
        foreach (DB::table('phase_gates')->where('project_id', $project)->orderByDesc('revision')->get()->unique('phase_id') as $gate) {
            if (! $gate->shared) {
                continue;
            }
            $news[] = ['ref' => ['type' => 'phase', 'id' => $gate->id], 'title' => $gate->name, 'kind' => 'Phase agreement', 'at' => $gate->responded_at ?? $gate->created_at, 'by' => $names->get($gate->author_id), 'state' => $gate->response ? str_replace('_', ' ', ucfirst($gate->response)) : ($gate->approval ? 'Waiting for approval' : 'Shared'), 'summary' => $gate->comment ?? implode(' · ', array_column(array_filter(json_decode($gate->items, true), fn ($i) => $i['shared'] ?? false), 'title'))];
        }
        foreach (DB::table('delivery_records as r')->leftJoin('delivery_record_history as h', fn ($q) => $q->on('h.record_id', '=', 'r.id')->on('h.revision', '=', 'r.revision'))->where('r.project_id', $project)->where('r.shared', true)->whereIn('r.kind', ['Report', 'Decision', 'Change', 'Risk', 'Issue'])->get(['r.id', 'r.kind', 'r.title', 'r.summary', 'r.status', 'r.updated_at', 'h.actor']) as $r) {
            $news[] = ['ref' => ['type' => 'record', 'id' => $r->id], 'title' => $r->title, 'kind' => $r->kind, 'summary' => $r->summary, 'at' => $r->updated_at, 'by' => preg_match('/^Member |Legacy control import/i', (string) $r->actor) ? __('Project team') : $r->actor, 'state' => $r->status];
        }
        usort($news, fn ($a, $b) => strtotime($b['at']) <=> strtotime($a['at']));

        return $news;
    }
}
