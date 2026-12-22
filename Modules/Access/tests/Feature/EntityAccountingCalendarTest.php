<?php

namespace Modules\Access\Tests\Feature;

use App\Contracts\Calendar\AccountingYears;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class EntityAccountingCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirms_only_the_exact_scoped_baseline_and_previews_a_short_year_without_changing_accounting_records(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $july = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'July entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 7]);
        $jan = LegalEntity::query()->where('organization_id', $org->id)->where('is_primary', true)->firstOrFail();
        $base = "/work/{$org->slug}/access/calendars/entities";
        $julUrl = "{$base}/{$july->id}";
        $janUrl = "{$base}/{$jan->id}";
        $snapshot = fn () => DB::table('fiscal_periods')->where('organization_id', $org->id)->orderBy('id')->get()->toJson();
        DB::table('fiscal_periods')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $july->id,
            'starts' => '2026-07-01', 'ends' => '2026-07-31', 'status' => 'closed', 'closed_at' => now(),
        ]);
        $periods = $snapshot();
        $this->actingAs($owner)->getJson($julUrl)->assertOk()->assertJsonPath('confirmed', null)
            ->assertJsonPath('candidate.start', '2026-07-01');
        $this->postJson($julUrl.'/confirm', ['starts_on' => '2025-07-01', 'ends_on' => '2026-06-30', 'confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->postJson($julUrl.'/confirm', ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'confirmed' => true])->assertRedirect();
        $this->postJson($janUrl.'/confirm', ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'confirmed' => true])->assertRedirect();
        $resolver = app(AccountingYears::class);
        expect($resolver->resolve($org->id, $july->id, '2026-06-30'))->toBeNull()
            ->and($resolver->resolve($org->id, $july->id, '2026-07-01')?->start)->toBe('2026-07-01')
            ->and($resolver->resolve($org->id, $jan->id, '2026-06-30')?->start)->toBe('2026-01-01')
            ->and($resolver->resolve($org->id, $july->id, '2027-07-01')?->confirmed)->toBeFalse();

        $this->getJson($julUrl.'?start_month=4')->assertOk()
            ->assertJsonPath('preview.first.start', '2027-07-01')->assertJsonPath('preview.first.end', '2028-03-31')
            ->assertJsonPath('preview.next.start', '2028-04-01')->assertJsonPath('preview.sameReferenceYear', false)
            ->assertJsonPath('preview.hasFutureEvidence', false);
        $this->getJson($janUrl.'?start_month=7')->assertOk()
            ->assertJsonPath('preview.first.start', '2027-01-01')->assertJsonPath('preview.first.end', '2027-06-30')
            ->assertJsonPath('preview.next.start', '2027-07-01')->assertJsonPath('preview.sameReferenceYear', true);
        $this->postJson($julUrl.'/confirm', ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'confirmed' => true])->assertUnprocessable();
        $this->assertDatabaseCount('entity_accounting_year_windows', 2);
        expect($snapshot())->toBe($periods)->and($july->refresh()->fiscal_year_start_month)->toBe(7);
        DB::table('fiscal_periods')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $july->id,
            'starts' => '2027-07-01', 'ends' => '2027-07-31', 'status' => 'open',
        ]);
        $counter = DB::table('numbering_schemes')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $july->id, 'document_type' => 'invoice',
            'pattern' => 'INV-{ENTITY}-{FY}-{SEQ}', 'reset' => 'fiscal_year', 'start_at' => 1, 'active' => true,
        ]);
        DB::table('numbering_counters')->insert([
            'organization_id' => $org->id, 'scheme_id' => $counter, 'period_key' => 'FY2027',
            'scope_key' => '', 'last_value' => 23,
        ]);
        $future = $snapshot();
        $this->getJson($julUrl.'?start_month=4')->assertJsonPath('preview.hasFutureEvidence', true)->assertJsonPath('preview.hasFiscalCounters', true);
        $this->getJson($janUrl.'?start_month=7')->assertJsonPath('preview.hasFutureEvidence', false);
        expect($snapshot())->toBe($future);
        $this->assertDatabaseHas('numbering_counters', ['scheme_id' => $counter, 'period_key' => 'FY2027', 'last_value' => 23]);
        $this->post("/work/{$org->slug}/access/entities/{$july->id}/archive")->assertRedirect();
        $this->getJson($julUrl)->assertNotFound();
        $this->assertDatabaseHas('entity_accounting_year_windows', ['legal_entity_id' => $july->id, 'starts_on' => '2026-07-01']);
    }

    public function test_refuses_a_baseline_conflicting_with_existing_periods_and_keeps_transitions_as_a_private_preview(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'July entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 7]);
        $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other office', 'other-office', 'XOF');
        $url = "/work/{$org->slug}/access/calendars/entities/{$entity->id}";
        $foreign = LegalEntity::query()->where('organization_id', $other->id)->firstOrFail();
        $this->actingAs($owner)->getJson("/work/{$org->slug}/access/calendars/entities/{$foreign->id}")->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
        $this->actingAs($owner)->getJson($url.'?start_month=4')->assertOk()->assertJsonPath('preview', null);
        DB::table('fiscal_periods')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id,
            'starts' => '2026-06-01', 'ends' => '2026-07-31', 'status' => 'closed', 'closed_at' => now(),
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('baselineConflict', true);
        $this->postJson($url.'/confirm', ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'confirmed' => true])->assertUnprocessable();
        $this->postJson($url.'/transition', ['start_month' => 4])->assertMethodNotAllowed();
        $this->assertDatabaseCount('entity_accounting_year_windows', 0);
    }

    public function test_projection_uses_only_fiscal_windows_inside_supported_iso_years(): void
    {
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'iso-calendar', 'XOF');
        $actor = $org->memberships()->firstOrFail();
        $entity = app(CreateLegalEntity::class)->handle($org, $actor, ['name' => 'July entity', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 7]);
        $url = "/work/{$org->slug}/access/calendars/entities/{$entity->id}";
        $this->actingAs($owner)->postJson($url.'/confirm', ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30', 'confirmed' => true])->assertRedirect();

        $resolver = app(AccountingYears::class);
        self::assertSame('9999-06-30', $resolver->resolve($org->id, $entity->id, '9999-06-30')?->end);
        self::assertNull($resolver->resolve($org->id, $entity->id, '9999-07-01'));
        self::assertNull($resolver->resolve($org->id, $entity->id, '0000-01-01'));
        self::assertNull($resolver->resolve($org->id, $entity->id, '2027-02-30'));
    }

    public function test_postgres_rejects_overlapping_windows_and_resolver_does_not_fill_a_known_gap(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('PostgreSQL range constraint.');
        }
        $this->seed(JurisdictionPackSeeder::class);
        $this->travelTo(Carbon::parse('2026-08-12 12:00'));
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Calendar office', 'calendar-office', 'XOF');
        $member = $org->memberships()->firstOrFail();
        $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
        $url = "/work/{$org->slug}/access/calendars/entities/{$entity->id}";
        $this->actingAs($owner)->postJson($url.'/confirm', ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'confirmed' => true])->assertRedirect();
        $insert = fn (string $start, string $end) => DB::table('entity_accounting_year_windows')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'start_month' => 1,
            'starts_on' => $start, 'ends_on' => $end, 'confirmed_by' => $member->id, 'confirmed_at' => now(),
        ]);
        try {
            DB::transaction(fn () => $insert('2026-12-31', '2027-12-31'));
            self::fail('The database accepted overlapping windows for the same legal entity.');
        } catch (QueryException $e) {
            self::assertSame('23P01', $e->getCode());
        }

        // A later confirmed row is possible at the storage layer but is not a supported B1 write.
        // A corrupt/imported gap must not appear as a projected year.
        $insert('2028-01-01', '2028-12-31');
        $resolver = app(AccountingYears::class);
        self::assertNull($resolver->resolve($org->id, $entity->id, '2027-05-15'));
        self::assertSame('2028-01-01', $resolver->resolve($org->id, $entity->id, '2028-05-15')?->start);
    }
}
