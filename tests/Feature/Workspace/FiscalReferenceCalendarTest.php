<?php

namespace Tests\Feature\Workspace;

use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Numbering\SchemeSummary;
use App\Models\Organization;
use App\Models\User;
use App\Support\Numbering\NumberingSchemes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

final class FiscalReferenceCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_fiscal_window_and_next_preview_continue_a_shared_stub_reference_sequence(): void
    {
        [$org, $entity] = $this->fixture();
        $date = '2027-05-12';
        $next = '2027-07-01';
        $this->travelTo(Carbon::parse($date.' 12:00'));
        $this->window($org, $entity, '2027-01-01', '2027-06-30', 7);
        $this->window($org, $entity, '2027-07-01', '2028-06-30', 7);
        app(NumberingSchemes::class)->save($org->id, 'journal_entry', $entity->id, '{SCOPE}-{FY}-{MM}-{SEQ:2}', 'fiscal_year', 1);
        $numbers = app(ReferenceNumbers::class);

        self::assertSame('ABC-2027-05-01', $numbers->preview($org->id, 'journal_entry', $date, $entity->id, 'ABC'));
        $this->assertDatabaseCount('numbering_counters', 0);
        self::assertSame('ABC-2027-05-01', DB::transaction(fn () => $numbers->next($org->id, 'journal_entry', $date, $entity->id, 'ABC')));
        self::assertSame('ABC-2027-07-02', $numbers->preview($org->id, 'journal_entry', $next, $entity->id, 'ABC'));
        $summary = collect($numbers->schemes($org->id))->first(fn (SchemeSummary $scheme): bool => $scheme->documentType === 'journal_entry' && $scheme->legalEntityId === $entity->id);
        self::assertNotNull($summary);
        self::assertSame('ABC-2027-07-02', $summary->nextYearNumber);
        self::assertSame('ABC-2027-07-02', DB::transaction(fn () => $numbers->next($org->id, 'journal_entry', $next, $entity->id, 'ABC')));
        $this->assertDatabaseCount('numbering_counters', 1);
        $this->assertDatabaseHas('numbering_counters', ['organization_id' => $org->id, 'period_key' => 'FY2027', 'last_value' => 2]);
    }

    public function test_fiscal_resets_without_a_token_still_fail_closed_for_unknown_and_wrong_entities(): void
    {
        [$org, $entity] = $this->fixture();
        $separate = app(CreateLegalEntity::class)->handle($org, $org->memberships()->firstOrFail(), [
            'name' => 'Separate fiscal settings', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 10,
        ]);
        $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other space', 'other-space', 'XOF');
        $wrong = LegalEntity::query()->where('organization_id', $foreign->id)->firstOrFail();
        $this->window($org, $entity, '2027-01-01', '2027-06-30', 7);

        $schemes = app(NumberingSchemes::class);
        $schemes->save($org->id, 'invoice', $entity->id, 'J-{FY}-{MM}-{SEQ:2}', 'fiscal_year', 1);
        // An older persisted scheme can have a fiscal reset without the fiscal token.
        DB::table('numbering_schemes')->where('organization_id', $org->id)->where('legal_entity_id', $entity->id)
            ->where('document_type', 'invoice')->update(['pattern' => 'LEG-{MM}-{SEQ:2}']);
        $schemes->save($org->id, 'invoice', $separate->id, 'SEP-{FY}-{SEQ:2}', 'fiscal_year', 1);
        $schemes->save($org->id, 'invoice', null, 'ORG-{FY}-{SEQ:2}', 'fiscal_year', 1);
        $numbers = app(ReferenceNumbers::class);

        foreach ([[$entity->id, '2026-12-31'], [$wrong->id, '2027-02-01']] as [$id, $date]) {
            try {
                DB::transaction(fn () => $numbers->next($org->id, 'invoice', $date, $id));
                self::fail('The allocator assigned a fiscal number without a scoped accounting year.');
            } catch (ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
        }
        $this->assertDatabaseCount('numbering_counters', 0);
        self::assertSame('LEG-05-01', DB::transaction(fn () => $numbers->next($org->id, 'invoice', '2027-05-12', $entity->id)));
        self::assertSame('LEG-07-02', $numbers->preview($org->id, 'invoice', '2027-07-01', $entity->id));
        self::assertSame('SEP-2026-01', $numbers->preview($org->id, 'invoice', '2027-07-01', $separate->id));
        $this->assertDatabaseHas('numbering_counters', ['organization_id' => $org->id, 'period_key' => 'FY2027', 'last_value' => 1]);
        $this->assertDatabaseCount('numbering_counters', 1);
    }

    public function test_rejected_historical_dates_do_not_materialize_a_missing_default_rule(): void
    {
        [$org, $entity] = $this->fixture();
        $this->window($org, $entity, '2027-01-01', '2027-06-30', 7);
        config(['numbering.types.invoice.pattern' => 'INV-{FY}-{SEQ:2}', 'numbering.types.invoice.reset' => 'fiscal_year']);
        $rules = DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'invoice');
        $rules->delete();
        $numbers = app(ReferenceNumbers::class);
        foreach (['preview', 'next'] as $method) {
            // Catch inside the caller transaction to prove no partial settings write even if it commits.
            DB::transaction(function () use ($numbers, $org, $entity, $method): void {
                try {
                    $numbers->{$method}($org->id, 'invoice', '2026-12-31', $entity->id);
                    self::fail('The historical accounting year has not been recorded.');
                } catch (ValidationException $e) {
                    self::assertArrayHasKey('date', $e->errors());
                }
            });
            self::assertFalse($rules->exists());
            $this->assertDatabaseCount('numbering_counters', 0);
        }

        self::assertSame('INV-2027-01', $numbers->preview($org->id, 'invoice', '2027-06-01', $entity->id));
        self::assertTrue($rules->exists());
        $this->assertDatabaseCount('numbering_counters', 0);
        self::assertSame('INV-2027-01', DB::transaction(fn () => $numbers->next($org->id, 'invoice', '2027-06-01', $entity->id)));
    }

    /** @return array{Organization,LegalEntity} */
    private function fixture(): array
    {
        $this->seed(JurisdictionPackSeeder::class);
        $user = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($user, 'Fiscal space', 'fiscal-space', 'XOF');
        $entity = app(CreateLegalEntity::class)->handle($org, $org->memberships()->firstOrFail(), [
            'name' => 'July business', 'legal_form' => 'SARL', 'country' => 'TG', 'fiscal_year_start_month' => 7,
        ]);

        return [$org, $entity];
    }

    private function window(Organization $org, LegalEntity $entity, string $from, string $to, int $month): void
    {
        DB::table('entity_accounting_year_windows')->insert([
            'organization_id' => $org->id, 'legal_entity_id' => $entity->id, 'starts_on' => $from, 'ends_on' => $to,
            'start_month' => $month, 'confirmed_by' => $org->memberships()->firstOrFail()->id, 'confirmed_at' => now(),
        ]);
    }
}
