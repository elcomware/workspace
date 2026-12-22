<?php

namespace Tests\Feature\Workspace\Delivery;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\AuditEvent;
use Modules\Delivery\Actions\AddVersion;
use Modules\Delivery\Actions\CreateDeliverable;
use Modules\Delivery\Actions\CreateProject;
use Modules\Delivery\Actions\PublishDeliverableVersion;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\DeliverableVersion;
use Modules\Delivery\Models\Project;
use Modules\Media\Models\Asset;
use Modules\Sales\Actions\CreateAccount;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

final class DeliverablePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_files_and_links_share_revisions_even_with_a_stale_parent(): void
    {
        [$org, $actor, $project, $file] = $this->fixture('delivery-publication');
        $parent = $this->deliverable($org, $actor, $project, 'Fictional report');
        $stale = Deliverable::query()->findOrFail($parent->id);
        $publish = app(PublishDeliverableVersion::class);
        $first = $publish->handle($org, $actor, $parent, $file->id);
        $this->assertSame(1, $first->revision);
        $this->assertNotNull($first->published_at);
        $this->assertSame('in_review', $parent->refresh()->status);
        $this->assertSame('draft', $stale->status);

        $link = app(AddVersion::class)->handle($org, $actor, $project, 'Fictional report', 'https://example.test/review', null, false);
        $this->assertSame(2, $link->revision);
        $this->assertNull($link->published_at);
        $second = $publish->handle($org, $actor, $stale, $file->id);
        $this->assertSame(3, $second->revision);
        $this->assertSame($parent->id, $second->deliverable_id);
        $this->assertSame($file->id, $second->file_id);
        $this->assertSame('in_review', $parent->refresh()->status);
        $this->assertSame([3, 2, 1], $parent->versions()->pluck('revision')->all());
        $this->assertSame(2, AuditEvent::query()->where('organization_id', $org->id)->where('action', 'delivery.deliverable_version.published')->count());
    }

    public function test_missing_stale_parent_and_foreign_file_do_not_publish(): void
    {
        [$org, $actor, $project, $file] = $this->fixture('delivery-owns');
        [$otherOrg, $otherActor, $otherProject, $otherFile] = $this->fixture('delivery-foreign');
        $parent = $this->deliverable($org, $actor, $project, 'Fictional parent');
        $removed = $this->deliverable($org, $actor, $project, 'Removed parent');
        $foreign = $this->deliverable($otherOrg, $otherActor, $otherProject, 'Foreign parent');
        // Delete the unversioned parent using a separate instance, leaving the caller's instance stale.
        Deliverable::query()->whereKey($removed->id)->delete();
        $publish = app(PublishDeliverableVersion::class);

        try {
            $publish->handle($org, $actor, $removed, $file->id);
            $this->fail('A missing parent must fail before allocating a revision.');
        } catch (ModelNotFoundException $error) {
            $this->assertSame(Deliverable::class, $error->getModel());
        }

        try {
            $publish->handle($org, $actor, $parent, $otherFile->id);
            $this->fail('A foreign asset must not be linked.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('file_id', $error->errors());
        }

        try {
            $publish->handle($org, $actor, $foreign, $file->id);
            $this->fail('A foreign deliverable must not be published.');
        } catch (NotFoundHttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        $this->assertSame(0, DeliverableVersion::query()->count());
        $this->assertSame(0, AuditEvent::query()->where('action', 'delivery.deliverable_version.published')->count());
        $this->assertSame('draft', $parent->refresh()->status);
    }

    /** @return array{Organization, Membership, Project, Asset} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic publication', $slug);
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $account = app(CreateAccount::class)->handle($org, $actor, [
            'name' => 'Synthetic account', 'kind' => 'public', 'status' => 'active', 'website' => null, 'country' => 'TG', 'owner_id' => $actor->id,
        ]);
        $project = app(CreateProject::class)->handle($org, $actor, [
            'account_id' => $account->id, 'contract_id' => null, 'code' => 'PRJ-PUB', 'name' => 'Synthetic project',
            'manager_id' => $actor->id, 'status' => 'active', 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'currency' => 'XOF',
        ]);
        $file = Asset::query()->create([
            'organization_id' => $org->id, 'disk' => 'local', 'object_key' => 'synthetic/'.$slug.'.pdf', 'original_name' => 'synthetic.pdf',
            'media_type' => 'application/pdf', 'bytes' => 100, 'sha256' => hash('sha256', $slug), 'scan_status' => 'clean', 'uploaded_by' => $actor->id,
        ]);

        return [$org, $actor, $project, $file];
    }

    private function deliverable(Organization $org, Membership $actor, Project $project, string $title): Deliverable
    {
        return app(CreateDeliverable::class)->handle($org, $actor, $project, [
            'output_id' => null, 'title' => $title, 'due_on' => '2026-12-31', 'status' => 'draft',
        ]);
    }
}
