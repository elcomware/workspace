<?php

namespace Modules\Access\Tests\Feature;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class EntityAccountingHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_retained_archived_calendar_can_be_read_only_by_managers_with_an_exact_recorded_date(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2029-03-12 12:00'));
        $owner = User::factory()->create();
        $organization = app(BootstrapOrganization::class)->handle($owner, 'Synthetic calendar office', 'archived-calendar', 'XOF');
        $actor = $organization->memberships()->firstOrFail();
        $sibling = app(CreateLegalEntity::class)->handle($organization, $actor, [
            'name' => 'Archived synthetic entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 7,
        ]);
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other calendar office', 'other-archived-calendar', 'XOF');
        $foreign = LegalEntity::query()->where('organization_id', $other->id)->firstOrFail();
        foreach ([['2026-01-01', '2026-06-30'], ['2026-07-01', '2027-06-30'], ['2028-07-01', '2029-06-30']] as [$start, $end]) {
            DB::table('entity_accounting_year_windows')->insert([
                'organization_id' => $organization->id, 'legal_entity_id' => $sibling->id, 'starts_on' => $start, 'ends_on' => $end,
                'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
            ]);
        }
        $base = "/work/{$organization->slug}/access/calendars";
        $read = "$base/entities/{$sibling->id}/history";
        $this->actingAs($owner)->get($read.'?as_of=2026-06-30')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('access/accounting-history')->where('entity.status', 'active')->where('lookup.window.start', '2026-01-01')
            ->where('lookup.window.end', '2026-06-30')->missing('lookup.window.confirmed_by'));
        $this->post("/work/{$organization->slug}/access/entities/{$sibling->id}/archive")->assertRedirect();
        $this->get($base)->assertInertia(fn (Assert $page) => $page
            ->has('entities', 1)->has('archivedEntities.data', 1)->where('archivedEntities.data.0.id', $sibling->id));
        $this->getJson("$base/entities/{$sibling->id}")->assertNotFound();
        $this->get($read)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('entity.status', 'archived')->where('lookup', null)->has('windows.data', 3)
            ->where('windows.data.0.start', '2028-07-01')->missing('windows.data.0.confirmed_by'));
        foreach (['2025-12-31', '2027-07-01', '2029-07-01'] as $unknown) {
            $this->get($read.'?as_of='.$unknown)->assertInertia(fn (Assert $page) => $page->where('lookup.date', $unknown)->where('lookup.window', null));
        }
        $this->getJson($read.'?as_of=2027-02-30')->assertUnprocessable()->assertJsonValidationErrors('as_of');
        $this->getJson($read.'?as_of=')->assertUnprocessable()->assertJsonValidationErrors('as_of');
        $this->getJson($read.'?as_of=0000-01-01')->assertUnprocessable()->assertJsonValidationErrors('as_of');
        $this->get("$base/entities/{$foreign->id}/history")->assertNotFound();
        foreach (['not-a-number', '0', '-1', '99999999999999999999999999999999'] as $invalidEntity) {
            $this->get("$base/entities/$invalidEntity/history")->assertNotFound();
        }
        $ordinaryUser = User::factory()->create();
        Membership::create(['organization_id' => $organization->id, 'user_id' => $ordinaryUser->id, 'status' => 'active']);
        $this->actingAs($ordinaryUser)->get($read)->assertForbidden();
        $this->assertDatabaseCount('entity_accounting_year_windows', 3);
    }

    public function test_history_pagination_has_stable_order_and_the_lookup_is_independent_of_the_page(): void
    {
        $this->withoutVite();
        $this->seed(JurisdictionPackSeeder::class);
        $owner = User::factory()->create();
        $organization = app(BootstrapOrganization::class)->handle($owner, 'Synthetic archive pagination', 'archive-pages', 'XOF');
        $actor = $organization->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $organization->id)->firstOrFail();
        foreach (range(2000, 2020) as $year) {
            DB::table('entity_accounting_year_windows')->insert([
                'organization_id' => $organization->id, 'legal_entity_id' => $entity->id,
                'starts_on' => $year.'-01-01', 'ends_on' => $year.'-12-31',
                'start_month' => 1, 'confirmed_by' => $actor->id, 'confirmed_at' => now(),
            ]);
        }

        $base = "/work/{$organization->slug}/access/calendars/entities/{$entity->id}/history";
        $this->actingAs($owner)->get($base)->assertInertia(fn (Assert $page) => $page
            ->has('windows.data', 20)->where('windows.currentPage', 1)->where('windows.lastPage', 2)
            ->where('windows.data.0.start', '2020-01-01')->where('windows.data.19.start', '2001-01-01'));
        $response = $this->get($base.'?page=2&as_of=2019-07-01')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('windows.data', 1)->where('windows.currentPage', 2)->where('windows.data.0.start', '2000-01-01')
            ->where('lookup.window.start', '2019-01-01')->where('lookup.window.end', '2019-12-31'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertDatabaseCount('entity_accounting_year_windows', 21);
    }
}
