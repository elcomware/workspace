<?php

namespace Tests\Feature\Workspace\Operations;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\PendingApprovals;
use App\Contracts\Workspace\PriorityContext;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Operations\Actions\CreatePurchaseOrder;
use Modules\Operations\Actions\SubmitPurchaseOrderForReview;
use Modules\Operations\Queries\ProcurementProcessHealth;
use Modules\Sales\Actions\CreateAccount;
use Tests\TestCase;

final class ProcurementApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_saves_without_reviewer_then_submits_once_to_an_independent_reviewer(): void
    {
        [$org, $owner, $vendor] = $this->fixture('procurement-review');
        $draft = app(CreatePurchaseOrder::class)->handle($org, $owner, ['vendor_id' => $vendor, 'project_id' => null, 'currency' => 'XOF', 'ordered_on' => '2026-12-01', 'lines' => [['description' => 'Synthetic equipment', 'quantity' => 2, 'unit_price' => '100.0000']]]);
        $this->assertNull($draft->approval_id);
        $this->assertDatabaseCount('approval_requests', 0);
        $this->assertDatabaseCount('approval_steps', 0);
        $this->assertSame(0, app(ProcurementProcessHealth::class)->forOrganization($org->id)['counts']['unknown']);
        $reference = $draft->reference;
        $submit = app(SubmitPurchaseOrderForReview::class);
        try {
            $submit->handle($org, $owner, $draft, $owner->id);
            $this->fail('Self-review should be rejected.');
        } catch (ValidationException) {
            $this->assertNull($draft->refresh()->approval_id);
        }
        $reviewerUser = User::factory()->create();
        $reviewer = Membership::create(['organization_id' => $org->id, 'user_id' => $reviewerUser->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->firstOrFail();
        app(GrantRoleAssignment::class)->handle($org, $owner, ['member_id' => $reviewer->id, 'role_id' => $role->id]);
        $submitted = $submit->handle($org, $owner, $draft, $reviewer->id);
        $this->assertNotNull($submitted->approval_id);
        $this->assertSame($reference, $submitted->reference);
        $this->assertDatabaseCount('approval_requests', 1);
        $this->assertDatabaseHas('approval_requests', ['id' => $submitted->approval_id, 'organization_id' => $org->id, 'protected_purpose' => 'procurement_order', 'status' => 'pending']);
        $this->assertDatabaseHas('approval_steps', ['request_id' => $submitted->approval_id, 'approver_id' => $reviewer->id, 'decision' => 'pending']);
        $context = new PriorityContext($org->id, $org->slug, $reviewerUser->id, $reviewer->id, ['approvals.decide', 'operations.manage'], '2026-12-01');
        $this->assertSame([], app(PendingApprovals::class)->priorities($context));
        $this->assertSame(1, app(PendingApprovals::class)->awaiting($org->id, $reviewer->id)->count);

        try {
            $submit->handle($org, $owner, $draft, $reviewer->id);
            $this->fail('Double submission should be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('approval_requests', 1);
        }
        $url = '/work/'.$org->slug.'/operations/orders/'.$draft->id.'/review';
        $this->actingAs(User::findOrFail($owner->user_id))->post($url, ['decision' => 'approved'])->assertForbidden();
        $this->actingAs($reviewerUser)->get($url)->assertOk();
        $stepId = DB::table('approval_steps')->where('request_id', $submitted->approval_id)->value('id');
        $generic = '/work/'.$org->slug.'/access/approvals/'.$submitted->approval_id.'/steps/'.$stepId.'/decide';
        $this->post($generic, ['decision' => 'approved'])->assertNotFound();
        $this->assertDatabaseHas('approval_requests', ['id' => $submitted->approval_id, 'status' => 'pending']);
        $this->post($url, ['decision' => 'approved'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('approval_requests', ['id' => $submitted->approval_id, 'status' => 'approved']);
        $this->assertDatabaseHas('purchase_orders', ['id' => $draft->id, 'reference' => $reference, 'status' => 'draft']);
        $this->assertSame(0, DB::table('journal_entries')->count());
    }

    public function test_reviewer_permission_is_rechecked_and_legacy_pending_order_is_not_reassigned(): void
    {
        [$org, $owner, $vendor] = $this->fixture('procurement-revoke');
        $user = User::factory()->create();
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        $role = Role::query()->where('organization_id', $org->id)->where('code', 'operations_officer')->firstOrFail();
        $this->actingAs($user)->get('/work/'.$org->slug.'/operations')->assertForbidden();
        $grant = app(GrantRoleAssignment::class)->handle($org, $owner, ['member_id' => $member->id, 'role_id' => $role->id]);
        $order = app(CreatePurchaseOrder::class)->handle($org, $owner, ['vendor_id' => $vendor, 'project_id' => null, 'currency' => 'XOF', 'ordered_on' => '2026-12-01', 'lines' => [['description' => 'Synthetic equipment', 'quantity' => 1, 'unit_price' => '10.0000']]]);
        $legacy = app(Approvals::class)->open($org, $owner, 'Legacy order without steps');
        DB::table('purchase_orders')->where('id', $order->id)->update(['approval_id' => $legacy]);
        $this->actingAs($user)->get('/work/'.$org->slug.'/operations')->assertInertia(fn (AssertableInertia $page) => $page->where('orders.0.approval_status', 'unassigned')->where('orders.0.canSubmit', false));
        $draft = app(CreatePurchaseOrder::class)->handle($org, $owner, ['vendor_id' => $vendor, 'project_id' => null, 'currency' => 'XOF', 'ordered_on' => '2026-12-01', 'lines' => [['description' => 'Other equipment', 'quantity' => 1, 'unit_price' => '20.0000']]]);
        $submitted = app(SubmitPurchaseOrderForReview::class)->handle($org, $owner, $draft, $member->id);
        $url = '/work/'.$org->slug.'/operations/orders/'.$draft->id.'/review';
        $this->get($url)->assertOk();
        $grant->delete();
        $this->get($url)->assertForbidden();
        $this->post($url, ['decision' => 'approved'])->assertForbidden();
        $this->assertDatabaseHas('approval_requests', ['id' => $submitted->approval_id, 'status' => 'pending']);
        $this->assertDatabaseHas('purchase_orders', ['id' => $order->id, 'approval_id' => $legacy]);
    }

    public function test_purchase_draft_keeps_supported_decimal_precision_without_silent_rounding(): void
    {
        [$org, $owner, $vendor] = $this->fixture('procurement-decimal');
        $base = ['vendor_id' => $vendor, 'project_id' => null, 'currency' => 'XOF', 'ordered_on' => '2026-12-01'];
        $create = app(CreatePurchaseOrder::class);
        $price = DB::getDriverName() === 'pgsql' ? '9999999999999999.1234' : '100.1234';
        $order = $create->handle($org, $owner, $base + ['lines' => [['description' => 'Exact fixture', 'quantity' => '0.000001', 'unit_price' => $price]]]);
        $line = $order->lines()->sole();
        $this->assertSame('0.000001', $line->quantity);
        $this->assertSame($price, $line->unit_price);
        foreach ([['1.0000001', '1'], ['1', '1.12345'], ['1', '-1']] as [$quantity, $unitPrice]) {
            try {
                $create->handle($org, $owner, $base + ['lines' => [['description' => 'Invalid fixture', 'quantity' => $quantity, 'unit_price' => $unitPrice]]]);
                $this->fail('Unsupported or negative precision must not be rounded.');
            } catch (ValidationException) {
                $this->assertDatabaseCount('purchase_orders', 1);
            }
        }
    }

    /** @return array{Organization, Membership, int} */
    private function fixture(string $slug): array
    {
        $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Procurement review QA', $slug, 'XOF');
        $owner = Membership::query()->where('organization_id', $org->id)->firstOrFail();
        $vendor = app(CreateAccount::class)->handle($org, $owner, ['name' => 'Synthetic vendor', 'kind' => 'company', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $owner->id]);

        return [$org, $owner, $vendor->id];
    }
}
