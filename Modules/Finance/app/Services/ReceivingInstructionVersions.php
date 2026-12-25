<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ConfigurationApproval;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Finance\ReceivingMethod;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Models\ReceivingInstructionVersion;

/** Independent staff review of a receiving destination, not a payment or bank connection. */
final class ReceivingInstructionVersions
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Approvals $approvals,
        private readonly AuditTrail $audit,
        private readonly LegalEntities $entities,
        private readonly JurisdictionPacks $jurisdictions,
        private readonly ReceivingInstructionEvidence $evidence,
    ) {}

    /** @param array<string,mixed> $input */
    public function submit(Organization $organization, Membership $actor, int $entityId, array $input): ReceivingInstructionVersion
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $input): ReceivingInstructionVersion {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $entity = $this->lockedEntity($organization, $entityId);
            $bankId = filter_var($input['bank_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $bank = $bankId === false ? null : $this->evidence->bank($organization->id, $entity, $bankId, true);
            if ($bank === null) {
                $this->invalid('bank_id', 'Choose an existing receiving account with a valid ledger mapping.');
            }
            $data = $this->terms($input, $bank);
            $latest = $this->scope($organization->id, $entityId, $entity->currency, $data['region'], $data['method'])->orderByDesc('version')->first();
            $expected = $input['expected_latest'] ?? null;
            if ($latest?->id !== $expected || $latest?->status === 'pending') {
                $this->invalid('expected_latest', 'Receiving instructions changed. Review the latest version.');
            }
            $this->noOverlap($organization->id, $entityId, $entity->currency, $data['region'], $data['method'], $data['effective_from'], $data['effective_to']);
            $reviewerId = filter_var($input['reviewer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $reviewer = $reviewerId === false ? null : Membership::query()->where('organization_id', $organization->id)->whereKey($reviewerId)->first();
            if ($reviewer === null || $reviewer->user_id === $actor->user_id || ! in_array($reviewerId, array_column($this->approvals->configurationReviewers($organization->id, $actor->user_id, $actor->user_id), 'id'), true)) {
                $this->invalid('reviewer_id', 'Choose an independent organisation access manager to review this version.');
            }
            $this->access->lockGlobalPermission($organization, $reviewer, 'finance.manage');
            $version = ReceivingInstructionVersion::create([
                'organization_id' => $organization->id, 'legal_entity_id' => $entityId,
                'bank_account_id' => $bank->id, 'ledger_account_id' => $bank->ledger_account_id,
                'version' => ($latest->version ?? 0) + 1, 'currency' => $entity->currency,
                'author_id' => $actor->id, 'reviewer_id' => $reviewerId, 'status' => 'pending',
                ...$data,
            ]);
            $binding = ReceivingInstructionEvidence::binding($version);
            $approvalId = $this->approvals->openConfiguration($organization, $actor, $reviewerId, new ConfigurationApproval($binding, $actor->user_id));
            $version->forceFill(['binding' => $binding, 'approval_id' => $approvalId])->save();
            $this->record($organization, $actor, $version, 'submitted');

            return $version;
        });
    }

    /**
     * The only decrypted read: named independent reviewer, pending exact revision, fresh global authority.
     *
     * @return array<string,mixed>
     */
    public function review(Organization $organization, Membership $actor, int $entityId, int $id): array
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $id): array {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
            $version = $this->version($organization, $entityId, $id);
            abort_unless($version->reviewer_id === $actor->id && $version->status === 'pending', 404);
            $this->assertBinding($version);
            $this->record($organization, $actor, $version, 'reviewed');

            return [...$this->row($version, $actor), 'destination' => $version->destination, 'routing' => $version->routing, 'binding' => $version->binding];
        });
    }

    public function decide(Organization $organization, Membership $actor, int $entityId, int $id, string $binding, string $decision): ReceivingInstructionVersion
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $id, $binding, $decision): ReceivingInstructionVersion {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
            $entity = $this->lockedEntity($organization, $entityId);
            $version = $this->version($organization, $entityId, $id, true);
            abort_unless($version->reviewer_id === $actor->id, 404);
            if ($version->status !== 'pending' || ! in_array($decision, ['approved', 'rejected'], true)) {
                $this->invalid('review', 'Receiving instructions changed. Review the latest version.');
            }
            $this->assertBinding($version);
            if (! hash_equals((string) $version->binding, $binding)) {
                $this->invalid('review', 'The reviewed configuration or source has changed. Reopen the exact version.');
            }
            if ($decision === 'approved') {
                if (! $this->evidence->matches($version, $entity, true) || ($version->effective_to !== null && $version->effective_to->toDateString() < now()->toDateString())) {
                    $this->invalid('bank_id', 'Choose an existing receiving account with a valid ledger mapping.');
                }
                $this->noOverlap($organization->id, $entityId, $version->currency, $version->region, $version->method->value, $version->effective_from->toDateString(), $version->effective_to?->toDateString());
            }
            $state = $this->approvals->decideConfiguration($organization, $actor, (int) $version->approval_id, $binding, $decision);
            if ($state !== $decision) {
                $this->invalid('review', 'Receiving instructions changed. Review the latest version.');
            }
            $version->forceFill(['status' => $state, 'decided_at' => now()])->save();
            $this->record($organization, $actor, $version, $state);

            return $version;
        });
    }

    public function revoke(Organization $organization, Membership $actor, int $entityId, int $id): ReceivingInstructionVersion
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $id): ReceivingInstructionVersion {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $entity = $this->entities->lock($organization->id, $entityId);
            abort_if($entity === null, 404);
            $version = $this->version($organization, $entityId, $id, true);
            if ($version->status !== 'approved') {
                $this->invalid('review', 'Receiving instructions changed. Review the latest version.');
            }
            $version->forceFill(['status' => 'revoked', 'revoked_at' => now(), 'revoked_by' => $actor->id])->save();
            $this->record($organization, $actor, $version, 'revoked');

            return $version;
        });
    }

    /** @return array<string,mixed> */
    public function workspace(Organization $organization, Membership $actor, int $entityId, int $before = 0): array
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $before): array {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $entity = $this->entities->find($organization->id, $entityId);
            abort_if($entity === null, 404);
            $rows = ReceivingInstructionVersion::query()->where('organization_id', $organization->id)->where('legal_entity_id', $entityId)
                ->when($before > 0, fn ($query) => $query->where('id', '<', $before))->orderByDesc('id')->limit(21)->get();
            $banks = DB::table('bank_accounts as b')
                ->join('ledger_accounts as a', fn ($j) => $j->on('a.organization_id', '=', 'b.organization_id')->on('a.legal_entity_id', '=', 'b.legal_entity_id')->on('a.id', '=', 'b.ledger_account_id'))
                ->where('b.organization_id', $organization->id)->where('b.legal_entity_id', $entityId)->where('b.currency', $entity->currency)
                ->where('a.active', true)->where('a.postable', true)->where('a.category', 'asset')->where('a.normal_side', 'debit')
                ->where(fn ($q) => $q->whereNull('a.role')->orWhereIn('a.role', ['cash', 'petty_cash']))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('bank_accounts as other')->whereColumn('other.organization_id', 'b.organization_id')->whereColumn('other.legal_entity_id', 'b.legal_entity_id')->whereColumn('other.ledger_account_id', 'b.ledger_account_id')->whereColumn('other.id', '<>', 'b.id'))
                ->orderBy('b.name')->orderBy('b.id')->limit(50)->get(['b.id', 'b.name', 'b.masked_number'])
                ->filter(fn ($b) => ReceivingInstructionEvidence::suffix($b->masked_number) !== null)
                ->map(fn ($b) => ['id' => (int) $b->id, 'name' => $b->name, 'masked' => ReceivingInstructionEvidence::mask(ReceivingInstructionEvidence::suffix($b->masked_number) ?? '')])->values()->all();
            $regions = [];
            foreach ($this->jurisdictions->countries() as $country) {
                if ($country->country !== null) {
                    $regions[$country->country] = $country->name;
                }
            }

            return [
                'rows' => $rows->take(20)->map(fn (ReceivingInstructionVersion $row): array => $this->row($row, $actor))->values()->all(),
                'next' => $rows->count() > 20 ? $rows[19]->id : null,
                'banks' => $entity->status === 'active' ? $banks : [],
                'regions' => array_map(fn ($code, $name) => ['code' => $code, 'name' => $name], array_keys($regions), array_values($regions)),
                'reviewers' => array_slice($this->approvals->configurationReviewers($organization->id, $actor->user_id, $actor->user_id), 0, 50),
                'currency' => $entity->currency,
            ];
        });
    }

    public function latestId(Organization $organization, Membership $actor, int $entityId, string $region, string $method): ?int
    {
        return DB::transaction(function () use ($organization, $actor, $entityId, $region, $method): ?int {
            $this->access->lockGlobalPermission($organization, $actor, 'finance.manage');
            $entity = $this->entities->find($organization->id, $entityId);
            abort_if($entity === null, 404);

            return $this->scope($organization->id, $entityId, $entity->currency, $region, $method)->orderByDesc('version')->first()?->id;
        });
    }

    /** @return array<string,mixed> */
    private function row(ReceivingInstructionVersion $version, Membership $actor): array
    {
        return [
            'id' => $version->id, 'version' => $version->version, 'method' => $version->method->value, 'region' => $version->region,
            'currency' => $version->currency, 'payee' => $version->payee, 'institution' => $version->institution,
            'maskedDestination' => $version->masked_destination, 'effectiveFrom' => $version->effective_from->toDateString(),
            'effectiveTo' => $version->effective_to?->toDateString(), 'status' => $version->status,
            'canReview' => $version->reviewer_id === $actor->id && $version->status === 'pending',
            'canRevoke' => $version->status === 'approved',
        ];
    }

    private function lockedEntity(Organization $organization, int $id): LegalEntitySummary
    {
        $entity = $this->entities->lock($organization->id, $id);
        abort_if($entity === null, 404);
        if ($entity->status !== 'active') {
            $this->invalid('entity', 'Choose an active legal entity.');
        }

        return $entity;
    }

    private function version(Organization $organization, int $entityId, int $id, bool $lock = false): ReceivingInstructionVersion
    {
        return ReceivingInstructionVersion::query()->where('organization_id', $organization->id)->where('legal_entity_id', $entityId)->whereKey($id)->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    /** @return Builder<ReceivingInstructionVersion> */
    private function scope(int $org, int $entity, string $currency, string $region, string $method): Builder
    {
        return ReceivingInstructionVersion::query()->where('organization_id', $org)->where('legal_entity_id', $entity)->where('currency', $currency)->where('region', $region)->where('method', $method);
    }

    private function noOverlap(int $org, int $entity, string $currency, string $region, string $method, string $from, ?string $to): void
    {
        if ($this->scope($org, $entity, $currency, $region, $method)->where('status', 'approved')->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $from))
            ->when($to !== null, fn ($q) => $q->where('effective_from', '<=', $to))->exists()) {
            $this->invalid('effective_from', 'An approved receiving method already covers these dates.');
        }
    }

    private function assertBinding(ReceivingInstructionVersion $version): void
    {
        if ($version->approval_id === null || $version->binding === null || ! hash_equals($version->binding, ReceivingInstructionEvidence::binding($version))) {
            $this->invalid('review', 'The reviewed configuration or source has changed. Reopen the exact version.');
        }
        $state = $this->approvals->configurationState($version->organization_id, $version->approval_id, $version->binding);
        if ($state === null || $state['status'] !== 'pending' || $state['requesterId'] !== $version->author_id || $state['reviewerId'] !== $version->reviewer_id) {
            $this->invalid('review', 'Receiving instructions changed. Review the latest version.');
        }
    }

    /** @param array<string,mixed> $input
     * @return array{method:string,region:string,payee:string,institution:string,destination:string,routing:?string,masked_destination:string,effective_from:string,effective_to:?string}
     */
    private function terms(array $input, BankAccount $bank): array
    {
        $method = ReceivingMethod::tryFrom($this->string($input, 'method'));
        $region = $this->string($input, 'region');
        if ($method === null || ! preg_match('/^[A-Z]{2}$/D', $region) || ! in_array($region, array_map(fn ($country) => $country->country, $this->jurisdictions->countries()), true)) {
            $this->invalid('method', 'Choose a supported receiving method and region.');
        }
        $payee = trim($this->string($input, 'payee'));
        $institution = trim($this->string($input, 'institution'));
        foreach (['payee' => $payee, 'institution' => $institution] as $field => $value) {
            if (! preg_match("/^[\\p{L}\\p{N}\\p{M} .,&’'()\\-]{2,100}$/uD", $value)) {
                $this->invalid($field, 'Enter a valid recipient or institution name.');
            }
        }
        $destination = strtoupper(str_replace([' ', '-'], '', trim($this->string($input, 'destination'))));
        $routing = trim($this->string($input, 'routing'));
        $routing = $routing === '' ? null : strtoupper($routing);
        $validDestination = $method === ReceivingMethod::Bank ? preg_match('/^[A-Z0-9]{6,34}$/D', $destination) : preg_match('/^\+[1-9][0-9]{7,14}$/D', $destination);
        if (! $validDestination || ($routing !== null && ($method !== ReceivingMethod::Bank || ! preg_match('/^[A-Z0-9]{3,20}$/D', $routing)))
            || ReceivingInstructionEvidence::suffix($bank->masked_number) !== substr($destination, -4)) {
            $this->invalid('destination', 'The receiving destination must match the mapped account.');
        }
        $from = $this->string($input, 'effective_from');
        $to = $this->string($input, 'effective_to');
        $to = $to === '' ? null : $to;
        if (! self::date($from) || $from < now()->toDateString() || ($to !== null && (! self::date($to) || $to < $from))) {
            $this->invalid('effective_from', 'Choose valid current or future effective dates.');
        }

        return ['method' => $method->value, 'region' => $region, 'payee' => $payee, 'institution' => $institution, 'destination' => $destination, 'routing' => $routing,
            'masked_destination' => ReceivingInstructionEvidence::mask(substr($destination, -4)), 'effective_from' => $from, 'effective_to' => $to];
    }

    /** @param array<string,mixed> $input */
    private function string(array $input, string $key): string
    {
        return is_string($input[$key] ?? null) ? $input[$key] : '';
    }

    private static function date(string $date): bool
    {
        return preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date) === 1 && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
    }

    private function record(Organization $org, Membership $actor, ReceivingInstructionVersion $version, string $action): void
    {
        $this->audit->record($org, $actor, 'finance.receiving_instruction.'.$action, 'receiving_instruction_version', $version->id, [
            'entity_id' => $version->legal_entity_id, 'bank_account_id' => $version->bank_account_id, 'approval_id' => $version->approval_id,
        ]);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
