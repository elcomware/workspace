<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Permission;
use Modules\Access\Models\Role;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Notifications\LearningRegistrationUpdate;
use Modules\Learning\Services\LearnerAccess;
use Tests\TestCase;

final class LearningOfferingTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_free_registration_is_independently_authorized_and_capacity_is_enforced(): void
    {
        expect(Schema::hasTable('learning_offerings'))->toBeTrue();
        [$org, $manager, $release] = $this->fixture('learning-offering');
        $create = app(CreateLearningOffering::class);
        $offering = $create->handle($org, $manager, $release->id, $release->root_node_id, 'en', 'cohort', 1, now()->subDay(), now()->addDays(10));
        expect($offering->state)->toBe('draft');
        $learner = User::factory()->create();
        $second = User::factory()->create();
        $request = app(RequestLearningRegistration::class);
        expect(fn () => $request->handle($learner, $offering->public_key))->toThrow(ValidationException::class);
        app(OpenLearningOffering::class)->handle($org, $manager, $offering->id);
        $registration = $request->handle($learner, $offering->public_key);
        $again = $request->handle($learner, $offering->public_key);
        expect($again->id)->toBe($registration->id)->and($registration->state)->toBe('requested')
            ->and(DB::table('learning_grants')->count())->toBe(0);
        $other = $request->handle($second, $offering->public_key);
        $decide = app(DecideLearningRegistration::class);
        $grant = $decide->handle($org, $manager, $registration->id, 'approve', null);
        expect($grant?->user_id)->toBe($learner->id)->and($grant?->release_id)->toBe($release->id)
            ->and(app(LearnerAccess::class)->active($learner, $grant->id)?->id)->toBe($grant->id)
            ->and(app(LearnerAccess::class)->active($second, $grant->id))->toBeNull();
        expect(fn () => $decide->handle($org, $manager, $other->id, 'approve', null))->toThrow(ValidationException::class);
        expect(DB::table('learning_grants')->count())->toBe(1);
        expect($decide->handle($org, $manager, $registration->id, 'approve', null)?->id)->toBe($grant->id);
        $change = app(ChangeLearningGrant::class);
        $change->handle($org, $manager, $grant->id, 'suspend', 'Pause course access');
        expect(app(LearnerAccess::class)->active($learner, $grant->id))->toBeNull();
        $change->handle($org, $manager, $grant->id, 'resume', 'Access restored');
        expect(app(LearnerAccess::class)->active($learner, $grant->id)?->id)->toBe($grant->id);
        expect(DB::table('learning_grant_events')->where('grant_id', $grant->id)->count())->toBe(2);
        app(OpenLearningOffering::class)->close($org, $manager, $offering->id);
        expect(app(LearnerAccess::class)->active($learner, $grant->id)?->id)->toBe($grant->id);
        expect(fn () => $request->handle(User::factory()->create(), $offering->public_key))->toThrow(ValidationException::class);
        $this->travel(11)->days();
        expect(app(LearnerAccess::class)->active($learner, $grant->id))->toBeNull();
        expect(DB::table('memberships')->where('user_id', $learner->id)->count())->toBe(0);
    }

    public function test_client_account_learning_access_is_separately_authorized_and_tenant_scoped(): void
    {
        $this->withoutVite();
        Notification::fake();
        [$org, $manager, $release] = $this->fixture('client-learning-access');
        $offering = app(CreateLearningOffering::class)->handle($org, $manager, $release->id, $release->root_node_id, 'en', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $manager, $offering->id);
        $learner = User::factory()->create();
        $other = User::factory()->create();
        $request = app(RequestLearningRegistration::class);
        $registration = $request->handle($learner, $offering->public_key);
        $request->handle($other, $offering->public_key);
        $path = '/work/'.$org->slug.'/access/client-accounts';
        $this->actingAs($manager->user)->get($path.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('canViewLearning', true)->has('learningAccess.rows', 1)
                ->where('learningAccess.rows.0.title', 'course')->where('learningAccess.rows.0.state', 'requested'));
        $grant = app(DecideLearningRegistration::class)->handle($org, $manager, $registration->id, 'approve', null);
        $this->get($path.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningAccess.rows.0.state', 'active')->where('learningAccess.rows.0.grantId', $grant->id));
        app(ChangeLearningGrant::class)->handle($org, $manager, $grant->id, 'suspend', 'Synthetic access pause');
        $this->get($path.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningAccess.rows.0.state', 'suspended'));
        app(ChangeLearningGrant::class)->handle($org, $manager, $grant->id, 'resume', 'Synthetic access restored');
        $learner->forceFill(['email_verified_at' => null])->save();
        $this->get($path.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningAccess.rows.0.state', 'unavailable'));
        $learner->forceFill(['email_verified_at' => now()])->save();
        app(ChangeLearningGrant::class)->handle($org, $manager, $grant->id, 'revoke', 'Synthetic access completed');
        $this->get($path.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningAccess.rows.0.state', 'revoked')->missing('learningAccess.rows.0.reason')->missing('learningAccess.rows.0.grade'));
        $foreign = User::factory()->create();
        $this->get($path.'?client='.$foreign->id.'&detail=learning')->assertNotFound();
        DB::enableQueryLog();
        $rows = app(ClientLearningAccessRecords::class)->read($org, $learner->id, true, 1);
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($rows['total'])->toBe(1)->and($queryCount)->toBeLessThanOrEqual(2);
        $permission = Permission::query()->where('organization_id', $org->id)->where('code', 'access.client_accounts.view')->sole();
        $role = Role::create(['organization_id' => $org->id, 'code' => 'client_learning_reader', 'title' => 'Client learning reader']);
        $role->permissions()->attach([$permission->id => ['organization_id' => $org->id]]);
        $reader = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $reader, $reader->name, 'client_learning_reader', $manager);
        $this->actingAs($reader)->get($path)->assertOk()->assertInertia(fn (Assert $p) => $p->where('canViewLearning', false)->where('learningAccess', null));
        $this->get($path.'?client='.$learner->id.'&detail=learning')->assertForbidden();
    }

    public function test_client_learning_changes_require_the_exact_resource_operation_and_preserve_other_grants(): void
    {
        $this->withoutVite();
        Notification::fake();
        [$org, $manager, $release] = $this->fixture('client-learning-change');
        $learner = User::factory()->create();
        $other = User::factory()->create();
        $request = app(RequestLearningRegistration::class);
        $decide = app(DecideLearningRegistration::class);
        foreach ([1, 2] as $i) {
            $offering = app(CreateLearningOffering::class)->handle($org, $manager, $release->id, $release->root_node_id, 'en', 'self_paced', null, null, null);
            app(OpenLearningOffering::class)->handle($org, $manager, $offering->id);
            $reg = $request->handle($learner, $offering->public_key);
            $grants[$i] = $decide->handle($org, $manager, $reg->id, 'approve', null);
        }
        $base = '/work/'.$org->slug.'/access/client-accounts/';
        $path = $base.$learner->id.'/learning/'.$grants[1]->id;
        $data = ['decision' => 'suspend', 'expected_state' => 'active', 'expected_revision' => 0, 'reason' => 'Synthetic access pause'];
        $request->handle($manager->user, $offering->public_key);
        $this->actingAs($manager->user)->get($base.'?client='.$manager->user_id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningOperations.suspend', false)->where('learningOperations.resume', false)->where('learningOperations.revoke', false));
        $this->postJson($path, $data)->assertRedirect();
        expect(app(LearnerAccess::class)->active($learner, $grants[1]->id))->toBeNull()
            ->and(app(LearnerAccess::class)->active($learner, $grants[2]->id))->not->toBeNull();
        $this->actingAs($learner)->get('/portal/learning/'.$grants[1]->id)->assertNotFound();
        $this->get('/portal/learning/'.$grants[2]->id)->assertOk();
        $this->actingAs($manager->user)->postJson($path, $data)->assertUnprocessable();
        $this->postJson($base.$other->id.'/learning/'.$grants[1]->id, ['decision' => 'resume', 'expected_state' => 'suspended', 'expected_revision' => 1, 'reason' => 'Wrong client'])->assertNotFound();
        $this->postJson($path, ['decision' => 'resume', 'expected_state' => 'suspended', 'expected_revision' => 1, 'reason' => ''])->assertUnprocessable();
        $this->postJson($path, ['decision' => 'resume', 'expected_state' => 'suspended', 'expected_revision' => 1, 'reason' => 'Synthetic restore'])->assertRedirect();
        expect(app(LearnerAccess::class)->active($learner, $grants[1]->id))->not->toBeNull();
        $this->actingAs($learner)->get('/portal/learning/'.$grants[1]->id)->assertOk();
        $this->actingAs($manager->user);
        $permissions = Permission::query()->where('organization_id', $org->id)->whereIn('code', ['access.client_accounts.view', 'access.client_learning.view', 'access.client_learning.suspend'])->pluck('id');
        $role = Role::create(['organization_id' => $org->id, 'code' => 'course_access_suspender', 'title' => 'Course access suspender']);
        foreach ($permissions as $permission) {
            $role->permissions()->attach([$permission => ['organization_id' => $org->id]]);
        }
        $operator = User::factory()->create();
        app(OrganizationProvisioning::class)->addMember($org, $operator, $operator->name, 'course_access_suspender', $manager);
        $this->actingAs($operator)->get($base.'?client='.$learner->id.'&detail=learning')->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('learningOperations.suspend', true)->where('learningOperations.resume', false)->where('learningOperations.revoke', false));
        $this->postJson($path, ['decision' => 'revoke', 'expected_state' => 'active', 'expected_revision' => 2, 'reason' => 'Not authorized'])->assertForbidden();
        $this->postJson($path, $data)->assertUnprocessable();
        $this->postJson($path, array_replace($data, ['expected_revision' => 2]))->assertRedirect();
        $this->postJson($path, ['decision' => 'resume', 'expected_state' => 'suspended', 'expected_revision' => 3, 'reason' => 'Not authorized'])->assertForbidden();
        $this->actingAs($manager->user)->postJson($path, ['decision' => 'revoke', 'expected_state' => 'suspended', 'expected_revision' => 3, 'reason' => 'Synthetic completed access'])->assertRedirect();
        expect(DB::table('learning_grant_events')->where('grant_id', $grants[1]->id)->count())->toBe(4)
            ->and(app(LearnerAccess::class)->active($learner, $grants[2]->id))->not->toBeNull();
    }

    public function test_foreign_release_and_unpublished_locale_are_rejected(): void
    {
        [$org, $manager, $release] = $this->fixture('learning-offering-local');
        [, , $foreign] = $this->fixture('learning-offering-foreign');
        $create = app(CreateLearningOffering::class);
        expect(fn () => $create->handle($org, $manager, $foreign->id, $foreign->root_node_id, 'en', 'self_paced', null, null, null))->toThrow(ValidationException::class)
            ->and(fn () => $create->handle($org, $manager, $release->id, $release->root_node_id, 'fr', 'self_paced', null, null, null))->toThrow(ValidationException::class);
        expect(DB::table('learning_offerings')->count())->toBe(0);
    }

    public function test_verified_client_registers_via_existing_portal_and_sees_only_own_registration(): void
    {
        $this->withoutVite();
        [$org, $manager, $release] = $this->fixture('learning-register');
        $offering = app(CreateLearningOffering::class)->handle($org, $manager, $release->id, $release->root_node_id, 'en', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $manager, $offering->id);
        $url = '/portal/learning/register/'.$offering->public_key;
        $learner = User::factory()->create();
        $this->actingAs($learner)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-registration')->where('offering.title', 'course')->where('offering.registrationState', null)->where('offering.remainingSeats', null)->where('offering.lessonCount', $offering->lesson_count)->where('buyerName', $learner->name)->has('buyerVerifiedAt'));
        $this->post($url)->assertRedirect();
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('offering.registrationState', 'requested'));
        $other = User::factory()->create();
        $this->actingAs($other)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('offering.registrationState', null));
        expect(DB::table('learning_grants')->count())->toBe(0);
    }

    public function test_staff_offering_workbench_is_tenant_scoped_and_can_create_open_and_approve(): void
    {
        $this->withoutVite();
        [$org,$manager,$release] = $this->fixture('learning-staff-offerings');
        [$foreign, $foreignManager, $foreignRelease] = $this->fixture('learning-staff-foreign');
        $foreignOffering = app(CreateLearningOffering::class)->handle($foreign, $foreignManager, $foreignRelease->id, $foreignRelease->root_node_id, 'en', 'self_paced', null, null, null);
        $path = "/work/{$org->slug}/learning/offerings";
        $this->actingAs($manager->user)->get($path.'?root='.$release->root_node_id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/offerings')->where('creation.releaseId', $release->id)->where('offerings.total', 0));
        $this->post($path, ['release' => $release->id, 'node' => $release->root_node_id, 'locale' => 'en', 'mode' => 'cohort', 'capacity' => 2, 'starts' => now()->toDateString(), 'ends' => now()->addDays(2)->toDateString()])->assertRedirect();
        $offering = DB::table('learning_offerings')->where('organization_id', $org->id)->first();
        $this->post($path.'/'.$offering->id.'/open')->assertRedirect();
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $this->get($path.'?offering='.$offering->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.id', $offering->id)->where('registrations.total', 1)->where('registrations.rows.0.name', $learner->name));
        $this->post($path.'/registrations/'.$registration->id.'/decision', ['decision' => 'approve'])->assertRedirect();
        expect(DB::table('learning_grants')->where('user_id', $learner->id)->count())->toBe(1);
        $this->get($path.'?offering='.$foreignOffering->id)->assertNotFound();
    }

    public function test_registration_status_mail_is_opt_in_current_identity_scoped_and_only_for_real_transitions(): void
    {
        Notification::fake();
        config(['learning.registration_notifications_enabled' => true]);
        [$org, $manager, $release] = $this->fixture('learning-registration-mail');
        $offering = app(CreateLearningOffering::class)->handle($org, $manager, $release->id, $release->root_node_id, 'en', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $manager, $offering->id);
        $learner = User::factory()->create(['locale' => 'fr-FR']);
        $request = app(RequestLearningRegistration::class);
        $registration = $request->handle($learner, $offering->public_key);
        $request->handle($learner, $offering->public_key);
        Notification::assertSentToTimes($learner, LearningRegistrationUpdate::class, 1);
        $pending = Notification::sent($learner, LearningRegistrationUpdate::class)->first();
        expect($pending->queue)->toBe('mail')->and($pending->afterCommit)->toBeTrue()
            ->and($pending->shouldSend($learner, 'mail'))->toBeTrue()
            ->and($pending->shouldSend(User::factory()->create(), 'mail'))->toBeFalse();
        $verifiedAt = $learner->email_verified_at;
        $learner->forceFill(['email_verified_at' => null])->save();
        expect($pending->shouldSend($learner, 'mail'))->toBeFalse();
        $learner->forceFill(['email_verified_at' => $verifiedAt])->save();
        $decide = app(DecideLearningRegistration::class);
        $decide->handle($org, $manager, $registration->id, 'approve', null);
        $decide->handle($org, $manager, $registration->id, 'approve', null);
        Notification::assertSentToTimes($learner, LearningRegistrationUpdate::class, 2);
        $approved = Notification::sent($learner, LearningRegistrationUpdate::class)->last();
        expect($pending->shouldSend($learner, 'mail'))->toBeFalse()
            ->and($approved->shouldSend($learner, 'mail'))->toBeTrue();
        expect($approved->toMail($learner)->subject)->toBe('Inscription confirmée')
            ->and($approved->toMail($learner)->actionUrl)->toBe(route('portal.learning.registration.show', ['key' => $offering->public_key]));
        $learner->forceFill(['email' => 'changed@example.test'])->save();
        expect($approved->shouldSend($learner, 'mail'))->toBeFalse();
        $rejectedLearner = User::factory()->create();
        $rejectedRegistration = $request->handle($rejectedLearner, $offering->public_key);
        $decide->handle($org, $manager, $rejectedRegistration->id, 'reject', 'Private reason');
        $rejection = Notification::sent($rejectedLearner, LearningRegistrationUpdate::class)->last();
        expect($rejection->shouldSend($rejectedLearner, 'mail'))->toBeTrue()
            ->and(implode(' ', $rejection->toMail($rejectedLearner)->introLines))->not->toContain('Private reason');
        config(['learning.registration_notifications_enabled' => false]);
        expect($approved->shouldSend($learner, 'mail'))->toBeFalse();
        $other = User::factory()->create();
        $request->handle($other, $offering->public_key);
        Notification::assertNotSentTo($other, LearningRegistrationUpdate::class);
    }

    /** @return array{Organization, Membership, CurriculumRelease} */
    private function fixture(string $slug): array
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic learning', $slug);
        $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $parent = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node;
            }
        }

        return [$org, $actor, app(PublishCurriculumRelease::class)->handle($org, $actor, $root->id, ['en'], 0)];
    }
}
