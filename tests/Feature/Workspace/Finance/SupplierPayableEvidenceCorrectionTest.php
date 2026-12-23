<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\ProposeSupplierPayableEvidence;
use Modules\Finance\Actions\ReviewSupplierPayableEvidence;
use Modules\Finance\Models\SupplierPayableEvidenceCorrection;
use Modules\Finance\Models\SupplierPayableEvidenceCorrectionDecision;
use Modules\Finance\Services\SupplierPayableEvidenceCorrections;
use Modules\Finance\Services\SupplierPayableEvidenceSource;

it('appends exact-head reviewed correction and withdrawal history without replacing source facts', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    $period = (int) DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->orderBy('id')->value('id');
    $author = Membership::query()->where('organization_id', $org->id)->whereHas('user', fn ($q) => $q->where('email', 'test@example.com'))->firstOrFail();
    $role = DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $author->id)->whereNull('unit_id')->value('role_id');
    $author->user()->firstOrFail()->forceFill(['email_verified_at' => now()])->save();
    $staff = function () use ($org, $role, $author): Membership {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $member = Membership::create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
        DB::table('role_assignments')->insert(['organization_id' => $org->id, 'member_id' => $member->id, 'role_id' => $role, 'granted_by' => $author->id, 'starts' => now()->subMinute(), 'ends' => null]);

        return $member;
    };
    $requester = $staff();
    $reviewer = $staff();
    $account = (int) DB::table('accounts')->where('organization_id', $org->id)->value('id');
    $cash = (int) DB::table('ledger_accounts')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('role', 'cash')->value('id');
    $vendor = (int) DB::table('ledger_accounts')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'class' => 4, 'category' => 'liability', 'normal_side' => 'credit', 'postable' => true, 'active' => true, 'role' => 'vendor', 'code' => '40991', 'name' => 'Synthetic role']);
    $entry = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-CORRECT', 'transaction_date' => '2026-06-01', 'description' => 'Synthetic evidence', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $author->id, 'posted_at' => '2026-06-02 12:00:00']);
    DB::table('journal_lines')->insert(['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $cash, 'debit' => '120.1255', 'credit' => '0']);
    $line = (int) DB::table('journal_lines')->insertGetId(['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $vendor, 'debit' => '0', 'credit' => '120.1255']);
    expect(class_exists(SupplierPayableEvidenceCorrections::class))->toBeTrue();
    $service = app(SupplierPayableEvidenceCorrections::class);
    $details = ['declared_account_id' => $account, 'source_document_ref' => 'SYN-DOC', 'source_locator' => 'REC.V1', 'source_issued_on' => '2026-05-01', 'stated_due_on' => '2026-09-01'];
    if (DB::getDriverName() !== 'pgsql') {
        expect(fn () => $service->propose($org, $requester, $entity, 1, null, 0, 'replace', 'dates', $details))->toThrow(DomainException::class);
        expect(DB::table('supplier_payable_evidence_corrections')->count())->toBe(0);

        return;
    }
    DB::table('entity_accounting_year_windows')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->delete();
    DB::table('entity_accounting_year_windows')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'starts_on' => '2025-07-01', 'ends_on' => '2026-06-30', 'start_month' => 7, 'confirmed_by' => $author->id, 'confirmed_at' => now()]);
    $root = app(ProposeSupplierPayableEvidence::class)->handle($org, $author, $entity, $line, $account, 'SYN-DOC', 'REC.V1', '2026-05-01', '2026-09-01');
    $otherEntry = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-OTHER-ROOT', 'transaction_date' => '2026-06-01', 'description' => 'Synthetic other assertion', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $author->id, 'posted_at' => '2026-06-02 12:00:00']);
    DB::table('journal_lines')->insert(['organization_id' => $org->id, 'entry_id' => $otherEntry, 'ledger_account_id' => $cash, 'debit' => '10.0000', 'credit' => '0']);
    $otherLine = (int) DB::table('journal_lines')->insertGetId(['organization_id' => $org->id, 'entry_id' => $otherEntry, 'ledger_account_id' => $vendor, 'debit' => '0', 'credit' => '10.0000']);
    $otherRoot = app(ProposeSupplierPayableEvidence::class)->handle($org, $author, $entity, $otherLine, $account, 'SYN-OTHER', 'OTHER.V1', '2026-05-01', '2026-09-01');
    $rootAction = app(ReviewSupplierPayableEvidence::class);
    expect(fn () => $service->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', $details))->toThrow(DomainException::class);
    $rootAction->handle($org, $reviewer, $entity, $root, 'confirm');
    expect(fn () => $service->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', $details))->toThrow(DomainException::class);
    $details['stated_due_on'] = '2026-10-01';
    $failingAudit = new class implements AuditTrail
    {
        public function record(Organization $organization, ?Membership $actor, string $action, string $entity, ?int $recordId = null, ?array $changes = null): void
        {
            throw new RuntimeException('Synthetic audit failure');
        }
    };
    $failingService = new SupplierPayableEvidenceCorrections(app(AccessControl::class), $failingAudit, app(SupplierPayableEvidenceSource::class));
    expect(fn () => $failingService->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', $details))->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect(DB::table('supplier_payable_evidence_corrections')->count())->toBe(0);
    expect(fn () => $service->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', ['declared_account_id' => $account]))->toThrow(DomainException::class);
    $first = $service->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', $details);
    expect(fn () => $service->propose($org, $requester, $entity, $root, null, 0, 'replace', 'dates', $details))->toThrow(DomainException::class);
    expect(fn () => $service->review($org, $author, $entity, $root, $first, 1, 'confirm'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->review($org, $requester, $entity, $root, $first, 1, 'confirm'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->review($org, $reviewer, $entity, $otherRoot, $first, 1, 'confirm'))->toThrow(DomainException::class);
    expect(fn () => $service->review($org, $reviewer, $entity, $root, $first, 2, 'confirm'))->toThrow(DomainException::class);
    expect(fn () => $failingService->review($org, $reviewer, $entity, $root, $first, 1, 'reject'))->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect(DB::table('supplier_payable_evidence_correction_decisions')->count())->toBe(0);
    $service->review($org, $reviewer, $entity, $root, $first, 1, 'reject');
    // Exact rejected metadata may be re-attested with explicit reason.
    $second = $service->propose($org, $requester, $entity, $root, $first, 1, 'replace', 'dates', $details);
    $accepted = $service->review($org, $reviewer, $entity, $root, $second, 2, 'confirm');
    expect(fn () => $service->propose($org, $author, $entity, $root, $second, 2, 'replace', 'dates', $details))->toThrow(DomainException::class);
    $rejectedWithdrawal = $service->propose($org, $author, $entity, $root, $second, 2, 'withdraw', 'retract_assertion', null);
    $service->review($org, $reviewer, $entity, $root, $rejectedWithdrawal, 3, 'reject');
    $reattested = $service->propose($org, $author, $entity, $root, $rejectedWithdrawal, 3, 'replace', 'reattest', $details);
    $service->review($org, $reviewer, $entity, $root, $reattested, 4, 'confirm');
    // Confirmed source becomes stale after a separately recorded synthetic reversal.
    $reversal = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-CORRECT-REVERSAL', 'transaction_date' => '2026-06-10', 'description' => 'Synthetic reversal', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $author->id, 'posted_at' => '2026-06-10 12:00:00', 'reversal_of_id' => $entry]);
    DB::table('journal_lines')->insert([
        ['organization_id' => $org->id, 'entry_id' => $reversal, 'ledger_account_id' => $cash, 'debit' => '0', 'credit' => '120.1255'],
        ['organization_id' => $org->id, 'entry_id' => $reversal, 'ledger_account_id' => $vendor, 'debit' => '120.1255', 'credit' => '0'],
    ]);
    expect(fn () => $service->propose($org, $requester, $entity, $root, $reattested, 4, 'replace', 'reattest', $details))->toThrow(DomainException::class);
    $withdraw = $service->propose($org, $requester, $entity, $root, $reattested, 4, 'withdraw', 'retract_assertion', null);
    expect(fn () => $service->review($org, $author, $entity, $root, $withdraw, 5, 'confirm'))->toThrow(AuthorizationException::class);
    $service->review($org, $reviewer, $entity, $root, $withdraw, 5, 'confirm');
    expect(fn () => $service->propose($org, $author, $entity, $root, $withdraw, 5, 'replace', 'dates', $details))->toThrow(DomainException::class);
    expect(fn () => SupplierPayableEvidenceCorrection::findOrFail($second)->delete())->toThrow(LogicException::class);
    expect(fn () => SupplierPayableEvidenceCorrectionDecision::findOrFail($accepted)->delete())->toThrow(LogicException::class);
    expect(DB::table('supplier_payable_evidence_proposals')->where('id', $root)->value('stated_due_on'))->toBe('2026-09-01');
    expect(DB::table('supplier_payable_evidence_corrections')->count())->toBe(5);
    expect(DB::table('supplier_payable_evidence_correction_decisions')->count())->toBe(5);
    expect(DB::table('journal_lines')->where('entry_id', $entry)->count())->toBe(2);
});
