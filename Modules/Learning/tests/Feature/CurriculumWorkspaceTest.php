<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Services\LearningOverview;
use Tests\TestCase;

final class CurriculumWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_authorized_staff_creates_curriculum_and_edits_second_language(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic learning studio', 'curriculum-screen');
        $url = "/work/{$org->slug}/learning";
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('learning/index')->where('overview.roots', 0)->where('overview.activeLearners', 0)->where('overview.liveCohorts', 0)->where('overview.awaitingReview', 0)->where('overview.programmes.total', 0)->where('overview.nextSessions', [])->where('workspace.navigation.canManageLearning', true));
        $this->post($url.'/nodes', ['kind' => 'course', 'locale' => 'en', 'title' => 'Digital foundations'])->assertRedirect();
        $nodeId = DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->value('id');
        $this->get($url.'?search=Digital')->assertOk()->assertInertia(fn (Assert $page) => $page->where('overview.programmes.total', 1)->where('overview.programmes.rows.0.title', 'Digital foundations')->where('overview.programmes.rows.0.progress', null));
        $this->get($url.'?search=No%20match')->assertOk()->assertInertia(fn (Assert $page) => $page->where('overview.programmes.total', 0));
        $this->get($url.'/curriculum?root='.$nodeId.'&locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('learning/curriculum')->where('selected.id', $nodeId)->where('selected.translation', null)
            ->where('selected.source.title', 'Digital foundations')->has('tree', 1));
        $this->put($url.'/nodes/'.$nodeId.'/translation', ['locale' => 'fr', 'revision' => 0, 'title' => 'Les bases du numérique', 'notes' => 'Notes'])->assertRedirect();
        $this->get($url.'/curriculum?root='.$nodeId.'&locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('selected.translation.title', 'Les bases du numérique')->where('selected.translation.state', 'draft')->has('tree', 1));
        $this->post($url.'/nodes/'.$nodeId.'/review', ['locale' => 'fr', 'revision' => 1])->assertRedirect();
        expect(DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->count())->toBe(1)
            ->and(DB::table('learning_curriculum_translations')->where('node_id', $nodeId)->count())->toBe(2);
        $service = app(LearningOverview::class);
        $measure = function () use ($service, $org) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $data = $service->load($org, 'en', '', 'all', 'all', 1);

                return [$data, count(DB::getQueryLog())];
            } finally {
                DB::disableQueryLog();
            }
        };
        [$one, $small] = $measure();
        foreach (range(1, 5) as $i) {
            $this->post($url.'/nodes', ['kind' => 'course', 'locale' => 'en', 'title' => 'Synthetic course '.$i])->assertRedirect();
        }
        [$many, $big] = $measure();
        expect($one['programmes']['rows'])->toHaveCount(1)->and($many['programmes']['rows'])->toHaveCount(3)->and($many['programmes']['total'])->toBe(6)->and($big)->toBe($small)->toBeLessThanOrEqual(18);

    }

    public function test_regular_staff_and_foreign_selection_denied(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic learning studio', 'staff-learning');
        $other = User::factory()->create();
        $foreign = app(BootstrapOrganization::class)->handle($other, 'Foreign learning studio', 'foreign-learning');
        $this->actingAs($other)->post("/work/{$foreign->slug}/learning/nodes", ['kind' => 'course', 'locale' => 'en', 'title' => 'FOREIGN'])->assertRedirect();
        $nodeId = DB::table('learning_curriculum_nodes')->where('organization_id', $foreign->id)->value('id');
        $this->actingAs($owner)->get("/work/{$org->slug}/learning/curriculum?root={$nodeId}")->assertNotFound();
        $member = User::factory()->create();
        Membership::query()->create(['organization_id' => $org->id, 'user_id' => $member->id, 'status' => 'active']);
        $this->actingAs($member)->get("/work/{$org->slug}/learning")->assertForbidden();
    }
}
