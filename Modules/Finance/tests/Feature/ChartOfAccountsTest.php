<?php

use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\ChartData;
use Modules\Finance\Services\LedgerChart;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Tests\TestCase;

use function Pest\Laravel\seed;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    seed(JurisdictionPackSeeder::class);
});

/** @return array{0: Organization, 1: Membership, 2: int} organisation, founder membership, primary entity id */
function chartOrg(string $name = 'Chart Studio', string $slug = 'chart-studio'): array
{
    $founder = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($founder, $name, $slug, 'XOF');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();
    $entityId = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');

    return [$org, $actor, $entityId];
}

it('gives an entity the 121 SYSCOHADA accounts with the roles the desk needs', function () {
    [$org, , $entityId] = chartOrg();

    $result = app(ApplyChartOfAccounts::class)->handle($org, $entityId);

    expect($result['created'])->toBe(121)
        ->and($result['outside'])->toBe([])
        ->and(LedgerAccount::query()->where('legal_entity_id', $entityId)->count())->toBe(121);
    foreach (['receivable' => '411', 'cash' => '521', 'sales' => '706', 'vat_collected' => '4431'] as $role => $code) {
        expect(LedgerChart::account($org->id, $role, $entityId)->code)->toBe($code);
    }
    $header = LedgerAccount::query()->where('legal_entity_id', $entityId)->where('code', '41')->firstOrFail();
    expect($header->postable)->toBeFalse()
        ->and(LedgerAccount::query()->where('legal_entity_id', $entityId)->where('code', '411')->firstOrFail()->parent_id)->toBe($header->id);
});

it('keeps the id and the journal lines of an old generic account when it is converted', function () {
    [$org, $actor, $entityId] = chartOrg();
    $cash = LedgerAccount::create(['organization_id' => $org->id, 'code' => '1000', 'name' => 'Operating Cash', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true, 'role' => 'cash']);
    $sales = LedgerAccount::create(['organization_id' => $org->id, 'code' => '4000', 'name' => 'Services', 'category' => 'income', 'normal_side' => 'credit', 'active' => true, 'role' => 'sales']);
    $other = LedgerAccount::create(['organization_id' => $org->id, 'code' => '9999', 'name' => 'Mystery', 'category' => 'expense', 'normal_side' => 'debit', 'active' => true]);
    $period = FiscalPeriod::create(['organization_id' => $org->id, 'starts' => '2026-01-01', 'ends' => '2026-01-31', 'status' => 'open']);
    $entry = JournalEntry::create(['organization_id' => $org->id, 'period_id' => $period->id, 'reference' => 'OLD-1', 'transaction_date' => '2026-01-10', 'description' => 'Old sale', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => now()]);
    DB::table('journal_lines')->insert([
        ['organization_id' => $org->id, 'entry_id' => $entry->id, 'ledger_account_id' => $cash->id, 'debit' => '500.0000', 'credit' => '0.0000', 'created_at' => now(), 'updated_at' => now()],
        ['organization_id' => $org->id, 'entry_id' => $entry->id, 'ledger_account_id' => $sales->id, 'debit' => '0.0000', 'credit' => '500.0000', 'created_at' => now(), 'updated_at' => now()],
    ]);

    $result = app(ApplyChartOfAccounts::class)->handle($org, $entityId);

    expect($cash->refresh()->code)->toBe('521')
        ->and($cash->name)->toBe('Banques locales')
        ->and($cash->pack_code)->toBe('TG')
        ->and($sales->refresh()->code)->toBe('706')
        ->and(DB::table('journal_lines')->where('entry_id', $entry->id)->pluck('ledger_account_id')->sort()->values()->all())->toBe(collect([$cash->id, $sales->id])->sort()->values()->all())
        ->and($result['outside'])->toBe(['9999'])
        ->and($other->refresh()->pack_code)->toBeNull()
        ->and($result['created'])->toBe(119);
});

it('changes nothing the second time', function () {
    [$org, , $entityId] = chartOrg();
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $first = LedgerAccount::query()->where('legal_entity_id', $entityId)->orderBy('id')->get()->map->only(['id', 'code', 'name', 'role', 'parent_id', 'postable', 'class'])->all();

    $again = app(ApplyChartOfAccounts::class)->handle($org, $entityId);

    expect($again['created'])->toBe(0)->and($again['updated'])->toBe(0)
        ->and(LedgerAccount::query()->where('legal_entity_id', $entityId)->orderBy('id')->get()->map->only(['id', 'code', 'name', 'role', 'parent_id', 'postable', 'class'])->all())->toBe($first);
});

it('gives each entity its own chart and never shows one organisation the accounts of another', function () {
    [$orgA, $actorA, $entityA] = chartOrg('Alpha', 'alpha');
    [$orgB, , $entityB] = chartOrg('Beta', 'beta');
    $second = app(CreateLegalEntity::class)->handle($orgA, $actorA, ['name' => 'Alpha Benin', 'legal_form' => 'SARL', 'country' => 'BJ']);

    app(ApplyChartOfAccounts::class)->handle($orgA, $entityA);
    app(ApplyChartOfAccounts::class)->handle($orgA, $second->id);
    app(ApplyChartOfAccounts::class)->handle($orgB, $entityB);

    expect(LedgerAccount::query()->where('organization_id', $orgA->id)->count())->toBe(242)
        ->and(LedgerAccount::query()->where('legal_entity_id', $second->id)->count())->toBe(121)
        ->and(LedgerAccount::query()->where('organization_id', $orgB->id)->where('legal_entity_id', $entityA)->count())->toBe(0)
        ->and(LedgerChart::account($orgA->id, 'cash', $second->id)->id)->not->toBe(LedgerChart::account($orgA->id, 'cash', $entityA)->id)
        ->and(fn () => app(ApplyChartOfAccounts::class)->handle($orgB, $entityA))->toThrow(ValidationException::class);
});

it('applies the chart the first time an account role is needed', function () {
    [$org, , $entityId] = chartOrg();

    expect(LedgerAccount::query()->where('legal_entity_id', $entityId)->count())->toBe(0)
        ->and(LedgerChart::account($org->id, 'cash')->code)->toBe('521')
        ->and(LedgerAccount::query()->where('legal_entity_id', $entityId)->count())->toBe(121);
});

it('treats a sub-account of an official account as part of the chart', function () {
    [$org, , $entityId] = chartOrg();
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $parent = LedgerChart::account($org->id, 'cash', $entityId);
    $sub = LedgerAccount::create(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'parent_id' => $parent->id, 'code' => '5211', 'name' => 'Ecobank Lomé', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true, 'class' => 5, 'postable' => true, 'pack_code' => 'TG']);

    $again = app(ApplyChartOfAccounts::class)->handle($org, $entityId);

    expect($again['outside'])->toBe([])
        ->and($sub->refresh()->pack_code)->toBe('TG')
        ->and(LedgerChart::keysByAccount($org->id, $entityId)[$sub->id])->toBe('cash');
});

it('displays the official chart name in the active language without changing the account', function () {
    [$org, , $entityId] = chartOrg();
    app(ApplyChartOfAccounts::class)->handle($org, $entityId);
    $entity = app(LegalEntities::class)->find($org->id, $entityId)
        ?? throw new RuntimeException('The chart fixture needs a legal entity.');

    $official = function () use ($org, $entity): string {
        $rows = app(ChartData::class)->accounts($org, $entity, '2026-12-31');

        foreach ($rows as $row) {
            if ($row['code'] === '101') {
                return (string) $row['officialName'];
            }
        }

        throw new RuntimeException('The chart fixture needs account 101.');
    };

    $previous = App::currentLocale();

    try {
        App::setLocale('en');
        expect($official())->toBe('Share capital');
        App::setLocale('fr');
        expect($official())->toBe('Capital social');
        expect(LedgerAccount::query()->ofEntity($org->id, $entityId)->where('code', '101')->value('name'))
            ->toBe('Capital social');
    } finally {
        App::setLocale($previous);
    }
});
