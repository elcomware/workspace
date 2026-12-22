<?php

namespace Tests\Feature\Workspace\Integrations;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Reporting\Actions\RunReport;
use Modules\Reporting\Models\Report;
use Modules\Reporting\Models\ReportRun;
use Tests\TestCase;

final class ReportingPayloadScopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unused_metadata_is_not_serialized_and_private_unit_runs_are_scoped(): void
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Private report workspace', 'private-report');
        $actor = $org->memberships()->sole();
        $other = User::factory()->create();
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $other->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->sole();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $role->id]);
        $private = Report::create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'name' => 'Private source sentinel', 'source' => 'sales_pipeline', 'chart_type' => 'bar', 'filters' => [], 'scope' => 'private']);
        $unit = Report::create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'name' => 'Unit source sentinel', 'source' => 'sales_pipeline', 'chart_type' => 'bar', 'filters' => [], 'scope' => 'unit']);
        $shared = Report::create(['organization_id' => $org->id, 'owner_id' => $actor->id, 'name' => 'Shared report sentinel', 'source' => 'sales_pipeline', 'chart_type' => 'bar', 'filters' => [], 'scope' => 'organization']);
        $url = '/work/private-report/reporting';
        $this->actingAs($other);
        foreach (range(1, 5) as $i) {
            ReportRun::create(['organization_id' => $org->id, 'report_id' => $private->id, 'requested_by' => $actor->id, 'generated_at' => now(), 'file_id' => null, 'parameters' => [], 'status' => 'completed']);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $small = $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('reports')->missing('runs')->missing('previews')->missing('sources')->missing('stats'))->assertDontSee('Private source sentinel');
        $smallQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        foreach (range(6, 500) as $i) {
            ReportRun::create(['organization_id' => $org->id, 'report_id' => $private->id, 'requested_by' => $actor->id, 'generated_at' => now(), 'file_id' => null, 'parameters' => [], 'status' => 'completed']);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $large = $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->missing('runs'))->assertDontSee('Private source sentinel');
        $largeQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($largeQueries)->toBe($smallQueries)->and(strlen((string) $large->getContent()))->toBeLessThan(strlen((string) $small->getContent()) + 800);
        $count = ReportRun::count();
        $this->post($url.'/'.$private->id.'/run')->assertNotFound();
        $this->post($url.'/'.$unit->id.'/run')->assertNotFound();
        $this->post($url.'/9223372036854775808/run')->assertNotFound();
        expect(ReportRun::count())->toBe($count);
        expect(fn () => app(RunReport::class)->handle($org, $member, $private))->toThrow(\InvalidArgumentException::class);
        $this->post($url.'/'.$shared->id.'/run')->assertRedirect();
        $this->actingAs($owner);
        $this->post($url.'/'.$private->id.'/run')->assertRedirect();
        $this->post($url.'/'.$unit->id.'/run')->assertNotFound();
        $this->post($url, ['name' => 'Unsupported unit report', 'source' => 'sales_pipeline', 'chart_type' => 'bar', 'scope' => 'unit'])->assertSessionHasErrors('scope');
        expect(ReportRun::count())->toBe($count + 2);
        $this->actingAs(User::factory()->create());
        $this->get($url)->assertNotFound();
        fwrite(STDOUT, 'Reporting 5/500 runs: queries '.$smallQueries.'/'.$largeQueries.', bytes '.strlen((string) $small->getContent()).'/'.strlen((string) $large->getContent())."\n");
    }
}
