<?php

namespace Tests\Feature\Workspace\Operations;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\NullApprovals;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Operations\Queries\ProcurementProcessHealth;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class ProcessHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_scoped_procurement_health_counts_real_approvals_and_oldest_request_dates(): void
    {
        [$org, $actor, $vendor] = $this->fixture('procurement-health');
        [$foreign, $foreignActor, $foreignVendor] = $this->fixture('procurement-outside');
        $this->order($foreign, $foreignActor, $foreignVendor, 'OUTSIDE', 'pending', '2026-01-01', '2026-01-01');
        $this->order($org, $actor, $vendor, 'LATER', 'pending', '2026-02-05', '2026-01-01');
        $oldest = $this->order($org, $actor, $vendor, 'OLDER', 'pending', '2026-02-01', '2026-04-01');
        $this->order($org, $actor, $vendor, 'ACCEPTED', 'approved', '2026-02-02', '2026-01-01');
        $this->order($org, $actor, $vendor, 'DECLINED', 'rejected', '2026-02-02', '2026-01-01');
        $data = app(ProcurementProcessHealth::class)->forOrganization($org->id);
        $this->assertSame(['pending' => 2, 'approved' => 1, 'rejected' => 1, 'unknown' => 0], $data['counts']);
        $this->assertSame(['OLDER', 'LATER'], array_column($data['oldestPending'], 'reference'));
        $this->assertSame(['id', 'reference', 'createdAt'], array_keys($data['oldestPending'][0]));
        $this->assertSame($oldest, $data['oldestPending'][0]['id']);
        $this->assertStringStartsWith('2026-02-01', $data['oldestPending'][0]['createdAt']);
        $unknown = (new ProcurementProcessHealth(new NullApprovals))->forOrganization($org->id);
        $this->assertSame(['pending' => 0, 'approved' => 0, 'rejected' => 0, 'unknown' => 4], $unknown['counts']);
        $this->assertSame([], $unknown['oldestPending']);
    }

    public function test_scoped_procurement_health_reads_approval_batches_without_record_writes(): void
    {
        [$org, $actor, $vendor] = $this->fixture('procurement-batches');
        for ($i = 0; $i < 503; $i++) {
            $this->order($org, $actor, $vendor, 'PO-'.$i, 'pending', $i >= 490 ? '2026-01-01' : '2026-02-01', '2026-06-01');
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $data = app(ProcurementProcessHealth::class)->forOrganization($org->id);
            $log = DB::getQueryLog();
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame(503, $data['counts']['pending']);
        $this->assertCount(12, $data['oldestPending']);
        $this->assertSame('PO-490', $data['oldestPending'][0]['reference']);
        $this->assertSame('PO-501', $data['oldestPending'][11]['reference']);
        $this->assertCount(6, $log);
        foreach ($log as $query) {
            $this->assertStringStartsWith('select', strtolower($query['query']));
        }
        $this->assertDatabaseCount('purchase_orders', 503);
        $this->assertDatabaseCount('approval_requests', 503);
    }

    public function test_process_health_route_and_navigation_require_org_wide_operations_capability(): void
    {
        [$org, $actor, $vendor] = $this->fixture('procurement-roles');
        [$foreign, $outside, $foreignVendor] = $this->fixture('procurement-roles-foreign');
        $this->order($org, $actor, $vendor, 'SCOPE-ONE', 'pending', '2026-02-01', '2026-01-01');
        $this->order($foreign, $outside, $foreignVendor, 'FOREIGN', 'pending', '2026-01-01', '2026-01-01');
        $url = '/work/'.$org->slug.'/operations/process-health';
        $owner = User::findOrFail($actor->user_id);
        $this->actingAs($owner)->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('operations/process-health')
            ->where('workspace.navigation.canViewProcessHealth', true)
            ->where('health.counts.pending', 1)
            ->where('health.oldestPending.0.reference', 'SCOPE-ONE'));
        $user = User::factory()->create();
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $this->actingAs($user)->get($url)->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('workspace.navigation.canViewProcessHealth', false));
        $ops = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->firstOrFail();
        $unit = Unit::create(['organization_id' => $org->id, 'code' => 'OPS', 'name' => 'Operations', 'kind' => 'department']);
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $ops->id, 'unit_id' => $unit->id, 'starts' => '2026-01-01']);
        $this->get($url)->assertForbidden();
        app(GrantRoleAssignment::class)->handle($org, $actor, ['member_id' => $member->id, 'role_id' => $ops->id, 'starts' => '2026-01-02']);
        $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('workspace.navigation.canViewProcessHealth', true));
        $this->actingAs(User::findOrFail($outside->user_id))->get($url)->assertNotFound();
    }

    /** @return array{Organization,Membership,int} */
    private function fixture(string $slug): array
    {
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Procurement QA', $slug, 'XOF');
        $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $account = app(CreateAccount::class)->handle($org, $actor, ['name' => 'Synthetic vendor', 'kind' => 'company', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id]);

        return [$org, $actor, $account->id];
    }

    private function order(Organization $org, Membership $actor, int $vendor, string $reference, string $state, string $created, string $ordered): int
    {
        $approval = app(Approvals::class)->open($org, $actor, 'Purchase order '.$reference);
        DB::table('approval_requests')->where('id', $approval)->update(['status' => $state, 'created_at' => $created, 'requested_at' => '2026-05-01']);

        return (int) DB::table('purchase_orders')->insertGetId(['organization_id' => $org->id, 'vendor_id' => $vendor, 'reference' => $reference, 'approval_id' => $approval, 'status' => 'draft', 'currency' => 'XOF', 'ordered_on' => $ordered]);
    }
}
