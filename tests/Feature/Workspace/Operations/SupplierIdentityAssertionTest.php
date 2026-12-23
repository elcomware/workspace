<?php

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Modules\Operations\Models\SupplierIdentityAssertion;
use Modules\Operations\Models\SupplierIdentityDecision;
use Modules\Operations\Services\SupplierIdentityAssertions;

it('records only internal independent supplier identity assertions with exact scoped revision history', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
    $owner = Membership::query()->where('organization_id', $org->id)->whereHas('user', fn ($q) => $q->where('email', 'test@example.com'))->firstOrFail();
    $owner->user()->firstOrFail()->forceFill(['email_verified_at' => now()])->save();
    $staff = function (string $code) use ($org, $owner): Membership {
        $user = User::factory()->create(['email_verified_at' => now()]);

        return app(OrganizationProvisioning::class)->addMember($org, $user, $user->name, $code, $owner);
    };
    $author = $staff('operations_officer');
    $otherAuthor = $staff('operations_officer');
    $reviewer = $staff('finance_officer');
    $account = (int) DB::table('accounts')->where('organization_id', $org->id)->value('id');
    $details = ['asserted_name' => 'Synthetic Fournisseur Échantillon', 'source_issuer_label' => 'SYNTHETIC-REGISTRY', 'asserted_identity_ref' => 'SYN-ID-1', 'source_record_ref' => 'SYN-REC-1', 'source_version_ref' => 'V1', 'observed_on' => '2026-06-09'];
    expect(class_exists(SupplierIdentityAssertions::class))->toBeTrue();
    $service = app(SupplierIdentityAssertions::class);
    $propose = fn () => $service->propose($org, $author, $entity, $account, null, 0, 'identify', 'initial', $details);
    if (DB::getDriverName() !== 'pgsql') {
        expect($propose)->toThrow(DomainException::class);
        expect(DB::table('supplier_identity_assertions')->count())->toBe(0);

        return;
    }
    $foreignUser = User::factory()->create(['email_verified_at' => now()]);
    $foreign = app(OrganizationProvisioning::class)->bootstrap($foreignUser, 'Synthetic other', 'synthetic-other-supplier', 'XOF');
    $foreignActor = Membership::query()->where('organization_id', $foreign->id)->where('user_id', $foreignUser->id)->firstOrFail();
    $foreignAccount = (int) DB::table('accounts')->insertGetId(['organization_id' => $foreign->id, 'name' => 'Synthetic foreign account', 'kind' => 'enterprise', 'status' => 'active']);
    $foreignEntity = (int) DB::table('legal_entities')->where('organization_id', $foreign->id)->value('id');
    expect(fn () => $service->propose($org, $reviewer, $entity, $account, null, 0, 'identify', 'initial', $details))->toThrow(AuthorizationException::class);
    expect(fn () => $service->propose($org, $foreignActor, $entity, $account, null, 0, 'identify', 'initial', $details))->toThrow(AuthorizationException::class);
    expect(fn () => $service->propose($org, $author, $entity, $foreignAccount, null, 0, 'identify', 'initial', $details))->toThrow(DomainException::class);
    expect(fn () => $service->propose($org, $author, $foreignEntity, $account, null, 0, 'identify', 'initial', $details))->toThrow(DomainException::class);
    expect(fn () => $service->propose($org, $author, $entity, $account, null, 0, 'identify', 'initial', array_replace($details, ['source_record_ref' => 'https://outside.test/file'])))->toThrow(DomainException::class);
    expect(fn () => $service->propose($org, $author, $entity, $account, null, 0, 'identify', 'initial', array_replace($details, ['observed_on' => '2026-06-11'])))->toThrow(DomainException::class);
    $otherAccount = (int) DB::table('accounts')->insertGetId(['organization_id' => $org->id, 'name' => 'Synthetic alternate account', 'kind' => 'enterprise', 'status' => 'active']);
    $unchanged = [];
    foreach (['accounts', 'purchase_orders', 'journal_entries', 'journal_lines'] as $table) {
        $unchanged[$table] = DB::table($table)->where('organization_id', $org->id)->count();
    }
    $accountBefore = (array) DB::table('accounts')->where('organization_id', $org->id)->where('id', $account)->first();
    $initial = $propose();
    expect(fn () => $service->review($org, $reviewer, $entity, $otherAccount, $initial, 1, 'confirm'))->toThrow(DomainException::class);
    expect(fn () => $propose())->toThrow(DomainException::class);
    expect(fn () => $service->review($org, $author, $entity, $account, $initial, 1, 'confirm'))->toThrow(AuthorizationException::class);
    expect(fn () => $service->review($org, $otherAuthor, $entity, $account, $initial, 1, 'confirm'))->toThrow(AuthorizationException::class);
    $originalDecision = $service->review($org, $reviewer, $entity, $account, $initial, 1, 'confirm');
    expect(fn () => $service->propose($org, $author, $entity, $account, $initial, 1, 'identify', 'identity_correction', $details))->toThrow(DomainException::class);
    $changed = array_replace($details, ['asserted_name' => 'Synthetic corrected identity']);
    $failingAudit = new class implements AuditTrail
    {
        public function record(Organization $organization, ?Membership $actor, string $action, string $entity, ?int $recordId = null, ?array $changes = null): void
        {
            throw new RuntimeException('Synthetic audit failure');
        }
    };
    $failing = new SupplierIdentityAssertions(app(AccessControl::class), $failingAudit, app(LegalEntities::class), app(ClientAccounts::class));
    expect(fn () => $failing->propose($org, $otherAuthor, $entity, $account, $initial, 1, 'identify', 'identity_correction', $changed))->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect(DB::table('supplier_identity_assertions')->count())->toBe(1);
    $correction = $service->propose($org, $otherAuthor, $entity, $account, $initial, 1, 'identify', 'identity_correction', $changed);
    expect(fn () => $service->review($org, $reviewer, $entity, $account, $initial, 1, 'confirm'))->toThrow(DomainException::class);
    expect(fn () => $service->review($org, $reviewer, $entity, $account, $correction, 1, 'confirm'))->toThrow(DomainException::class);
    // Grant prior author and correction requester finance authority: separation must still deny both.
    $financeRole = (int) DB::table('roles')->where('organization_id', $org->id)->where('code', 'finance_officer')->value('id');
    foreach ([$author, $otherAuthor] as $member) {
        DB::table('role_assignments')->insert(['organization_id' => $org->id, 'member_id' => $member->id, 'role_id' => $financeRole, 'granted_by' => $owner->id, 'starts' => now()->subMinute(), 'ends' => null]);
        expect(fn () => $service->review($org, $member, $entity, $account, $correction, 2, 'confirm'))->toThrow(AuthorizationException::class);
    }
    expect(fn () => $failing->review($org, $reviewer, $entity, $account, $correction, 2, 'reject'))->toThrow(RuntimeException::class, 'Synthetic audit failure');
    expect(DB::table('supplier_identity_decisions')->count())->toBe(1);
    $service->review($org, $reviewer, $entity, $account, $correction, 2, 'reject');
    $reattested = $service->propose($org, $otherAuthor, $entity, $account, $correction, 2, 'identify', 'reattest', $changed);
    $service->review($org, $reviewer, $entity, $account, $reattested, 3, 'confirm');
    $withdrawal = $service->propose($org, $author, $entity, $account, $reattested, 3, 'withdraw', 'withdraw', null);
    expect(fn () => $service->review($org, $otherAuthor, $entity, $account, $withdrawal, 4, 'confirm'))->toThrow(AuthorizationException::class);
    $service->review($org, $reviewer, $entity, $account, $withdrawal, 4, 'confirm');
    expect(fn () => $service->propose($org, $author, $entity, $account, $withdrawal, 4, 'identify', 'reattest', $details))->toThrow(DomainException::class);
    expect(fn () => SupplierIdentityAssertion::findOrFail($initial)->delete())->toThrow(LogicException::class);
    expect(fn () => SupplierIdentityDecision::findOrFail($originalDecision)->delete())->toThrow(LogicException::class);
    expect(DB::table('supplier_identity_assertions')->where('id', $initial)->value('asserted_name'))->toBe($details['asserted_name']);
    expect(DB::table('supplier_identity_assertions')->count())->toBe(4);
    expect(DB::table('supplier_identity_decisions')->count())->toBe(4);
    $audit = DB::table('audit_events')->where('organization_id', $org->id)->where('entity', 'supplier_identity_assertion')->pluck('changes')->implode(' ');
    expect($audit)->not->toContain('Échantillon', 'SYN-ID-1', 'SYN-REC-1');
    foreach ($unchanged as $table => $count) {
        expect(DB::table($table)->where('organization_id', $org->id)->count())->toBe($count);
    }
    expect((array) DB::table('accounts')->where('organization_id', $org->id)->where('id', $account)->first())->toBe($accountBefore);
});
