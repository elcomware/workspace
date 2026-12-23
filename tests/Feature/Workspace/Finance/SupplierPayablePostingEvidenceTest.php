<?php

use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Services\SupplierPayablePostingEvidence;

it('recognizes only exact current-scope posted liability line evidence without implying remaining payable', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    $period = (int) DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->orderBy('id')->value('id');
    $member = (int) DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->value('manager_id');
    $cash = (int) DB::table('ledger_accounts')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('role', 'cash')->value('id');
    $liability = ['organization_id' => $org->id, 'legal_entity_id' => $entity, 'class' => 4, 'category' => 'liability', 'normal_side' => 'credit', 'postable' => true, 'active' => true];
    $vendor = (int) DB::table('ledger_accounts')->insertGetId($liability + ['role' => 'vendor', 'code' => '40991', 'name' => 'Synthetic verified role']);
    $unknown = (int) DB::table('ledger_accounts')->insertGetId($liability + ['role' => null, 'code' => '40199', 'name' => 'Synthetic no role']);
    $record = function (string $ref, string $day, int $account, string $status = 'posted', ?int $reverses = null) use ($org, $entity, $period, $member, $cash): array {
        $entry = (int) DB::table('journal_entries')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period,
            'journal_code' => 'AC', 'reference' => $ref, 'transaction_date' => $day,
            'description' => 'Synthetic payable source, not supplier identity', 'currency' => 'XOF', 'status' => $status,
            'posted_by' => $status === 'posted' ? $member : null, 'posted_at' => $status === 'posted' ? $day.' 12:00:00' : null,
            'reversal_of_id' => $reverses,
        ]);
        DB::table('journal_lines')->insert([
            'organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $cash,
            'debit' => $reverses === null ? '120.1255' : '0', 'credit' => $reverses === null ? '0' : '120.1255',
        ]);
        $line = (int) DB::table('journal_lines')->insertGetId([
            'organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $account,
            'debit' => $reverses === null ? '0' : '120.1255', 'credit' => $reverses === null ? '120.1255' : '0',
        ]);

        return [$entry, $line];
    };
    [$entry, $line] = $record('SYN-AP-SOURCE', '2026-06-01', $vendor);
    [, $unidentifiedLine] = $record('SYN-AP-UNIDENTIFIED', '2026-06-02', $unknown);
    [, $draft] = $record('SYN-AP-DRAFT', '2026-06-03', $vendor, 'draft');
    [, $reversal] = $record('SYN-AP-REVERSAL', '2026-06-10', $vendor, reverses: $entry);
    $reader = app(SupplierPayablePostingEvidence::class);
    if (DB::getDriverName() !== 'pgsql') {
        expect($reader->find($org->id, $entity, 'XOF', $line, '2026-06-09'))->toBeNull();

        return;
    }
    $expected = ['lineId' => $line, 'entryId' => $entry, 'effectiveOn' => '2026-06-01', 'currency' => 'XOF', 'originalAmount' => '120.1255'];
    expect($reader->find($org->id, $entity, 'XOF', $line, '2026-06-09'))->toEqual($expected)
        ->and($reader->find($org->id, $entity, 'XOF', $line, '2026-06-10'))->toBeNull()
        ->and($reader->find($org->id, $entity, 'USD', $line, '2026-06-09'))->toBeNull()
        ->and($reader->find($org->id + 10000, $entity, 'XOF', $line, '2026-06-09'))->toBeNull()
        ->and($reader->find($org->id, $entity + 10000, 'XOF', $line, '2026-06-09'))->toBeNull()
        ->and($reader->find($org->id, $entity, 'XOF', $unidentifiedLine, '2026-06-09'))->toBeNull()
        ->and($reader->find($org->id, $entity, 'XOF', $draft, '2026-06-09'))->toBeNull()
        ->and($reader->find($org->id, $entity, 'XOF', $reversal, '2026-06-10'))->toBeNull()
        ->and($reader->find($org->id, $entity, 'XOF', $line, '2026-05-31'))->toBeNull();
});
