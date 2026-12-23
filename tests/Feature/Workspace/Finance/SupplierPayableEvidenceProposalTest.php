<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\ProposeSupplierPayableEvidence;
use Modules\Finance\Actions\ReviewSupplierPayableEvidence;
use Modules\Finance\Models\SupplierPayableEvidenceDecision;
use Modules\Finance\Models\SupplierPayableEvidenceProposal;

it('records only an exact internal liability assertion with independent immutable decision', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    $period = (int) DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->orderBy('id')->value('id');
    $actor = Membership::query()->where('organization_id', $org->id)->whereHas('user', fn ($q) => $q->where('email', 'test@example.com'))->firstOrFail();
    $actor->user()->firstOrFail()->forceFill(['email_verified_at' => now()])->save();
    $other = Membership::query()->where('organization_id', $org->id)->where('id', '!=', $actor->id)->firstOrFail();
    $account = (int) DB::table('accounts')->where('organization_id', $org->id)->value('id');
    $cash = (int) DB::table('ledger_accounts')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('role', 'cash')->value('id');
    $vendor = (int) DB::table('ledger_accounts')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'class' => 4, 'category' => 'liability', 'normal_side' => 'credit', 'postable' => true, 'active' => true, 'role' => 'vendor', 'code' => '40991', 'name' => 'Synthetic role']);
    $entry = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-ASSERT', 'transaction_date' => '2026-06-01', 'description' => 'Synthetic evidence', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => '2026-06-02 12:00:00']);
    DB::table('journal_lines')->insert(['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $cash, 'debit' => '120.1255', 'credit' => '0']);
    $line = (int) DB::table('journal_lines')->insertGetId(['organization_id' => $org->id, 'entry_id' => $entry, 'ledger_account_id' => $vendor, 'debit' => '0', 'credit' => '120.1255']);
    $submit = fn () => app(ProposeSupplierPayableEvidence::class)->handle($org, $actor, $entity, $line, $account, 'SYN-DOC-1', 'RECORD-1.V1', '2026-05-01', '2026-09-01');
    if (DB::getDriverName() !== 'pgsql') {
        expect($submit)->toThrow(DomainException::class);
        expect(DB::table('supplier_payable_evidence_proposals')->count())->toBe(0);

        return;
    }
    // Confirmed test-only window, without changing any accounting configuration.
    DB::table('entity_accounting_year_windows')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->delete();
    expect($submit)->toThrow(DomainException::class);
    DB::table('entity_accounting_year_windows')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'starts_on' => '2025-07-01', 'ends_on' => '2026-06-30', 'start_month' => 7, 'confirmed_by' => $actor->id, 'confirmed_at' => now()]);
    // Grant the same current role to an independent verified user in this synthetic fixture.
    $other->user()->firstOrFail()->forceFill(['email_verified_at' => now()])->save();
    $role = DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $actor->id)->whereNull('unit_id')->value('role_id');
    $grant = DB::table('role_assignments')->insertGetId(['organization_id' => $org->id, 'member_id' => $other->id, 'role_id' => $role, 'granted_by' => $actor->id, 'starts' => now()->subMinute(), 'ends' => null]);
    expect(fn () => app(ProposeSupplierPayableEvidence::class)->handle($org, $actor, $entity, $line, $account, 'https://example.com/doc', 'RECORD-1', '2026-05-01', '2026-09-01'))->toThrow(DomainException::class);
    expect(fn () => app(ProposeSupplierPayableEvidence::class)->handle($org, $actor, $entity, $line, PHP_INT_MAX, 'SYN-DOC-1', 'RECORD-1', '2026-05-01', '2026-09-01'))->toThrow(DomainException::class);
    $foreignUser = User::factory()->create();
    $foreign = app(OrganizationProvisioning::class)->bootstrap($foreignUser, 'Synthetic foreign', 'synthetic-foreign', 'XOF');
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->where('user_id', $foreignUser->id)->firstOrFail();
    $foreignAccount = (int) DB::table('accounts')->insertGetId(['organization_id' => $foreign->id, 'name' => 'Synthetic foreign account', 'kind' => 'enterprise', 'status' => 'active']);
    $foreignEntity = (int) DB::table('legal_entities')->where('organization_id', $foreign->id)->value('id');
    $propose = app(ProposeSupplierPayableEvidence::class);
    expect(fn () => $propose->handle($org, $actor, $entity, $line, $foreignAccount, 'SYN-FOREIGN', 'RECORD-2', '2026-05-01', '2026-09-01'))->toThrow(DomainException::class);
    expect(fn () => $propose->handle($org, $actor, $foreignEntity, $line, $account, 'SYN-FOREIGN', 'RECORD-2', '2026-05-01', '2026-09-01'))->toThrow(DomainException::class);
    expect(fn () => $propose->handle($org, $foreignActor, $entity, $line, $account, 'SYN-FOREIGN', 'RECORD-2', '2026-05-01', '2026-09-01'))->toThrow(AuthorizationException::class);
    expect(fn () => $propose->handle($org, $actor, $entity, $line, $account, 'SYN-FUTURE', 'RECORD-2', '2026-06-11', '2026-09-01'))->toThrow(DomainException::class);
    expect(DB::table('supplier_payable_evidence_proposals')->count())->toBe(0);
    $id = $submit();
    $proposal = SupplierPayableEvidenceProposal::findOrFail($id);
    expect($proposal->original_amount)->toBe('120.1255')->and($proposal->effective_on)->toBe('2026-06-01')
        ->and($proposal->fiscal_ends_on)->toBe('2026-06-30')->and($proposal->stated_due_on)->toBe('2026-09-01');
    expect($submit)->toThrow(DomainException::class);
    $review = app(ReviewSupplierPayableEvidence::class);
    expect(fn () => $review->handle($org, $actor, $entity, $id, 'confirm'))->toThrow(AuthorizationException::class);
    $decision = $review->handle($org, $other, $entity, $id, 'confirm');
    expect(DB::table('supplier_payable_evidence_decisions')->where('id', $decision)->value('outcome'))->toBe('confirm');
    expect(fn () => $review->handle($org, $other, $entity, $id, 'reject'))->toThrow(DomainException::class);
    expect(fn () => $proposal->delete())->toThrow(LogicException::class);
    expect(fn () => SupplierPayableEvidenceDecision::findOrFail($decision)->delete())->toThrow(LogicException::class);
    expect(DB::table('audit_events')->where('organization_id', $org->id)->where('entity', 'supplier_payable_evidence_proposal')->count())->toBe(2);
    $audit = DB::table('audit_events')->where('organization_id', $org->id)->where('entity', 'supplier_payable_evidence_proposal')->pluck('changes')->implode(' ');
    expect($audit)->not->toContain('SYN-DOC-1', 'RECORD-1', '120.1255');
    expect(DB::table('journal_lines')->where('entry_id', $entry)->count())->toBe(2);

    // A second synthetic original is reviewed only if its posting remains eligible.
    $staleEntry = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-STALE', 'transaction_date' => '2026-06-01', 'description' => 'Synthetic original', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => '2026-06-02 12:00:00']);
    DB::table('journal_lines')->insert(['organization_id' => $org->id, 'entry_id' => $staleEntry, 'ledger_account_id' => $cash, 'debit' => '120.1255', 'credit' => '0']);
    $staleLine = (int) DB::table('journal_lines')->insertGetId(['organization_id' => $org->id, 'entry_id' => $staleEntry, 'ledger_account_id' => $vendor, 'debit' => '0', 'credit' => '120.1255']);
    $stale = $propose->handle($org, $actor, $entity, $staleLine, $account, 'SYN-STALE', 'RECORD-STALE.V1', '2026-05-01', '2026-09-01');
    $reversal = (int) DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'period_id' => $period, 'journal_code' => 'AC', 'reference' => 'SYN-REVERSAL', 'transaction_date' => '2026-06-10', 'description' => 'Synthetic reversal', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $actor->id, 'posted_at' => '2026-06-10 12:00:00', 'reversal_of_id' => $staleEntry]);
    DB::table('journal_lines')->insert([
        ['organization_id' => $org->id, 'entry_id' => $reversal, 'ledger_account_id' => $cash, 'debit' => '0', 'credit' => '120.1255'],
        ['organization_id' => $org->id, 'entry_id' => $reversal, 'ledger_account_id' => $vendor, 'debit' => '120.1255', 'credit' => '0'],
    ]);
    expect(fn () => $review->handle($org, $other, $entity, $stale, 'confirm'))->toThrow(DomainException::class);
    expect(fn () => $review->handle($org, $foreignActor, $entity, $stale, 'reject'))->toThrow(AuthorizationException::class);
    expect(DB::table('supplier_payable_evidence_decisions')->where('proposal_id', $stale)->exists())->toBeFalse();
    DB::table('role_assignments')->where('id', $grant)->update(['ends' => now()]);
    expect(fn () => $review->handle($org, $other, $entity, $stale, 'reject'))->toThrow(AuthorizationException::class);
    expect(DB::table('supplier_payable_evidence_decisions')->where('proposal_id', $stale)->exists())->toBeFalse();
    DB::table('role_assignments')->insert(['organization_id' => $org->id, 'member_id' => $other->id, 'role_id' => $role, 'granted_by' => $actor->id, 'starts' => now(), 'ends' => null]);
    $rejected = $review->handle($org, $other, $entity, $stale, 'reject');
    expect(DB::table('supplier_payable_evidence_decisions')->where('id', $rejected)->value('outcome'))->toBe('reject');
});
