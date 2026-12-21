<?php

use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Organization;
use App\Models\User;
use App\Support\Numbering\NumberingSchemes;
use App\Support\Numbering\NumberPattern;
use Carbon\CarbonImmutable;
use Database\Seeders\NumberingDefaultsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\LegalEntity;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function numberingOrg(string $slug = 'numbers-one'): Organization
{
    return app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Numbers '.$slug, $slug, 'XOF');
}

function takeNumber(int $org, string $type, string $date, ?int $entity = null, string $scope = ''): string
{
    return DB::transaction(fn (): string => app(ReferenceNumbers::class)->next($org, $type, $date, $entity, $scope));
}

it('gives a new organisation every default pattern and the seeder is idempotent', function () {
    $org = numberingOrg();
    $types = array_keys(config('numbering.types'));

    expect(DB::table('numbering_schemes')->where('organization_id', $org->id)->count())->toBe(count($types));

    $this->seed(NumberingDefaultsSeeder::class);
    $this->seed(NumberingDefaultsSeeder::class);

    expect(DB::table('numbering_schemes')->where('organization_id', $org->id)->count())->toBe(count($types))
        ->and(DB::table('numbering_schemes')->where('organization_id', $org->id)->where('document_type', 'invoice')->value('pattern'))->toBe('INV-{YYYY}-{SEQ:5}');
});

it('numbers invoices in order and starts again each year', function () {
    $org = numberingOrg();

    expect(takeNumber($org->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00001')
        ->and(takeNumber($org->id, 'invoice', '2026-03-02'))->toBe('INV-2026-00002')
        ->and(takeNumber($org->id, 'invoice', '2027-01-05'))->toBe('INV-2027-00001')
        ->and(takeNumber($org->id, 'invoice', '2026-12-30'))->toBe('INV-2026-00003');
});

it('restarts payslips each month and counts projects per client code', function () {
    $org = numberingOrg();

    expect(takeNumber($org->id, 'payslip', '2026-11-30'))->toBe('PAY-202611-0001')
        ->and(takeNumber($org->id, 'payslip', '2026-12-01'))->toBe('PAY-202612-0001')
        ->and(takeNumber($org->id, 'payslip', '2026-12-02'))->toBe('PAY-202612-0002')
        ->and(takeNumber($org->id, 'project', '2026-12-01', null, 'LOM'))->toBe('LOM-01')
        ->and(takeNumber($org->id, 'project', '2026-12-01', null, 'LOM'))->toBe('LOM-02')
        ->and(takeNumber($org->id, 'project', '2026-12-01', null, 'SAV'))->toBe('SAV-01');
});

it('uses the journal code and the fiscal year of the legal entity', function () {
    $org = numberingOrg();
    $entity = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
    $entity->forceFill(['fiscal_year_start_month' => 7])->save();

    expect(takeNumber($org->id, 'journal_entry', '2026-08-01', $entity->id, 'VT'))->toBe('VT-2026-00001')
        ->and(takeNumber($org->id, 'journal_entry', '2027-02-01', $entity->id, 'VT'))->toBe('VT-2026-00002')
        ->and(takeNumber($org->id, 'journal_entry', '2027-08-01', $entity->id, 'VT'))->toBe('VT-2027-00001')
        ->and(takeNumber($org->id, 'journal_entry', '2027-08-01', $entity->id, 'AC'))->toBe('AC-2027-00001');
});

it('refuses a scoped number without a scope', function () {
    $org = numberingOrg();

    expect(fn () => takeNumber($org->id, 'project', '2026-12-01'))->toThrow(InvalidArgumentException::class);
});

it('refuses to hand out a number outside a transaction', function () {
    $org = numberingOrg();
    // RefreshDatabase wraps the test in one transaction, so leave it to prove the guard.
    $level = DB::transactionLevel();
    for ($i = 0; $i < $level; $i++) {
        DB::rollBack();
    }

    expect(fn () => app(ReferenceNumbers::class)->next($org->id, 'invoice', '2026-01-01'))->toThrow(LogicException::class);
    DB::beginTransaction();
});

it('gives the number back when the save is rolled back', function () {
    $org = numberingOrg();

    try {
        DB::transaction(function () use ($org): void {
            app(ReferenceNumbers::class)->next($org->id, 'invoice', '2026-03-01');
            throw new RuntimeException('save failed');
        });
    } catch (RuntimeException) {
    }

    expect(takeNumber($org->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00001');
});

it('never shares counters between organisations', function () {
    $a = numberingOrg('numbers-a');
    $b = numberingOrg('numbers-b');

    expect(takeNumber($a->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00001')
        ->and(takeNumber($a->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00002')
        ->and(takeNumber($b->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00001');
});

it('gives 20 different numbers for 20 separate transactions', function () {
    $org = numberingOrg();

    $numbers = [];
    for ($i = 0; $i < 20; $i++) {
        $numbers[] = takeNumber($org->id, 'receipt', '2026-05-01');
    }

    expect(array_unique($numbers))->toHaveCount(20)
        ->and($numbers[19])->toBe('RCT-2026-00020');
});

it('keeps numbers already given when the pattern changes, and previews the next one', function () {
    $org = numberingOrg();
    $first = takeNumber($org->id, 'invoice', '2026-03-01');

    app(NumberingSchemes::class)->save($org->id, 'invoice', null, 'FAC/{YY}/{SEQ:3}', 'yearly', 1);

    expect($first)->toBe('INV-2026-00001')
        ->and(app(ReferenceNumbers::class)->preview($org->id, 'invoice', '2026-03-02'))->toBe('FAC/26/002')
        ->and(takeNumber($org->id, 'invoice', '2026-03-02'))->toBe('FAC/26/002');
});

it('rejects patterns that could repeat or that are too long', function () {
    $org = numberingOrg();
    $schemes = app(NumberingSchemes::class);

    foreach ([
        ['INV-{SEQ:5}', 'yearly'],
        ['INV-{YYYY}', 'yearly'],
        ['INV-{SEQ:5}-{SEQ:3}', 'never'],
        ['INV-{SEQ:9}', 'never'],
        ['INV-{WHAT}-{SEQ:3}', 'never'],
        ['INV {SEQ:3}', 'never'],
        ['{YYYY}-{SEQ:3}', 'monthly'],
        ['A{SEQ:3}', 'fiscal_year'],
        ['VERYLONGPREFIXTHATGOESON-{YYYY}-{SEQ:8}-{SCOPE}-{ENTITY}', 'yearly'],
    ] as [$pattern, $reset]) {
        expect(fn () => $schemes->save($org->id, 'invoice', null, $pattern, $reset, 1))->toThrow(ValidationException::class);
    }

    expect(NumberPattern::validate('{ENTITY}/{YYYY}{MM}/{SEQ:6}', 'monthly'))->toBeNull();
});

it('lets the starting number change only before any number is used', function () {
    $org = numberingOrg();
    $schemes = app(NumberingSchemes::class);

    $schemes->save($org->id, 'invoice', null, 'INV-{YYYY}-{SEQ:5}', 'yearly', 100);
    expect(takeNumber($org->id, 'invoice', '2026-01-01'))->toBe('INV-2026-00100');

    expect(fn () => $schemes->save($org->id, 'invoice', null, 'INV-{YYYY}-{SEQ:5}', 'yearly', 500))->toThrow(ValidationException::class);
});

it('uses an own pattern for one legal entity and falls back to the organisation otherwise', function () {
    $org = numberingOrg();
    $primary = LegalEntity::query()->where('organization_id', $org->id)->firstOrFail();
    $second = LegalEntity::create([
        'organization_id' => $org->id, 'name' => 'Second', 'legal_form' => 'SARL', 'country' => 'TG', 'currency' => 'XOF',
        'pack_code' => 'TG', 'fiscal_year_start_month' => 1, 'is_primary' => false, 'status' => 'active',
    ]);

    expect($primary->code)->toBe('TG1')->and($second->code)->toBe('TG2');

    app(NumberingSchemes::class)->save($org->id, 'invoice', $second->id, '{ENTITY}-{YYYY}-{SEQ:4}', 'yearly', 1);

    expect(takeNumber($org->id, 'invoice', '2026-03-01', $second->id))->toBe('TG2-2026-0001')
        ->and(takeNumber($org->id, 'invoice', '2026-03-01', $primary->id))->toBe('INV-2026-00001')
        ->and(takeNumber($org->id, 'invoice', '2026-03-01'))->toBe('INV-2026-00002');

    expect(fn () => app(NumberingSchemes::class)->save($org->id, 'client', $second->id, 'C-{SEQ:3}', 'never', 1))->toThrow(ValidationException::class);

    app(NumberingSchemes::class)->restoreDefault($org->id, 'invoice', $second->id);
    expect(takeNumber($org->id, 'invoice', '2026-03-01', $second->id))->toBe('INV-2026-00003');
});

it('puts the default pattern back without touching earlier numbers', function () {
    $org = numberingOrg();
    $schemes = app(NumberingSchemes::class);
    $schemes->save($org->id, 'client', null, 'KL-{SEQ:3}', 'never', 1);
    expect(takeNumber($org->id, 'client', '2026-03-01'))->toBe('KL-001');

    $schemes->restoreDefault($org->id, 'client', null);

    expect(takeNumber($org->id, 'client', '2026-03-01'))->toBe('CL-0002');
});

it('reads numbers back out of a pattern', function () {
    expect(NumberPattern::parse('INV-{YYYY}-{SEQ:5}', 'yearly', 'INV-2026-00042'))->toBe(['sequence' => 42, 'period' => '2026', 'scope' => ''])
        ->and(NumberPattern::parse('PAY-{YYYY}{MM}-{SEQ:4}', 'monthly', 'PAY-202612-0007'))->toBe(['sequence' => 7, 'period' => '2026-12', 'scope' => ''])
        ->and(NumberPattern::parse('{SCOPE}-{SEQ:2}', 'never', 'LOM-03'))->toBe(['sequence' => 3, 'period' => 'all', 'scope' => 'LOM'])
        ->and(NumberPattern::parse('INV-{YYYY}-{SEQ:5}', 'yearly', 'JE-1'))->toBeNull()
        ->and(NumberPattern::fiscalYear(CarbonImmutable::parse('2026-03-01'), 7))->toBe(2025);
});
