<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\BankAccount;

/** @phpstan-import-type Preview from BankStatementComparison */
final class BankReconciliation
{
    public function __construct(
        private readonly BankStatementComparison $comparison,
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
    ) {}

    /** @return array{eligible:bool,reason:?string,receipt:?string,report:array<string,mixed>} */
    public function prepare(Organization $org, User $user, int $entity, int $bank, string $from, string $through, string $opening, string $closing, string $source): array
    {
        $this->actor($org, $user);
        $this->source($source);
        $report = $this->comparison->preview($org, $user, $entity, $bank, $from, $through, $opening, $closing, true);
        $reason = $this->reason($org, $bank, $from, $through, $report);
        $receipt = null;
        if ($reason === null) {
            $receipt = Crypt::encryptString(json_encode($this->identity($org, $user, $entity, $bank, $source, $report) + ['expires' => now()->addMinutes(10)->timestamp], JSON_THROW_ON_ERROR));
        }
        unset($report['evidence']);

        return ['eligible' => $reason === null, 'reason' => $reason, 'receipt' => $receipt, 'report' => $report];
    }

    /** @return array{id:int,from:string,through:string,recordedAt:string} */
    public function confirm(Organization $org, User $user, int $entity, int $bank, string $from, string $through, string $opening, string $closing, string $source, string $receipt): array
    {
        $this->actor($org, $user);
        $this->source($source);
        try {
            $provided = json_decode(Crypt::decryptString($receipt), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            abort(409, __('The reconciliation preview must be refreshed.'));
        }
        abort_unless(is_array($provided) && is_int($provided['expires'] ?? null) && $provided['expires'] >= now()->timestamp, 409, __('The reconciliation preview must be refreshed.'));

        return DB::transaction(function () use ($org, $user, $entity, $bank, $from, $through, $opening, $closing, $source, $provided): array {
            BankAccount::query()->ofEntity($org->id, $entity)->whereKey($bank)->lockForUpdate()->firstOrFail();
            abort_if($provided['expires'] < now()->timestamp, 409, __('The reconciliation preview must be refreshed.'));
            $actor = $this->actor($org, $user);
            $currentUser = User::query()->findOrFail($actor->user_id);
            $report = $this->comparison->preview($org, $currentUser, $entity, $bank, $from, $through, $opening, $closing, true);
            abort_if($this->reason($org, $bank, $from, $through, $report) !== null, 409, __('The reconciliation evidence changed or is incomplete.'));
            $expected = $this->identity($org, $user, $entity, $bank, $source, $report) + ['expires' => $provided['expires']];
            abort_unless($expected === $provided, 409, __('The reconciliation evidence changed or is incomplete.'));
            $actor = $this->actor($org, $currentUser);
            $recorded = now()->toISOString();
            $evidence = $report['evidence'] ?? [];
            unset($report['evidence']);
            $id = DB::table('bank_reconciliation_records')->insertGetId([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'bank_id' => $bank, 'recorded_by' => $actor->id,
                'from' => $from, 'through' => $through, 'currency' => $report['bank']['currency'], 'source_reference' => trim($source),
                'closing' => $report['statement']['closing'], 'fingerprint' => $evidence['fingerprint'] ?? '',
                'evidence' => json_encode($report, JSON_THROW_ON_ERROR), 'evidence_at' => $evidence['capturedAt'] ?? $recorded, 'recorded_at' => $recorded,
            ]);
            $this->audit->record($org, $actor, 'bank.reconciliation_recorded', 'bank_reconciliation_record', (int) $id, ['entityId' => $entity, 'bankId' => $bank]);

            return ['id' => (int) $id, 'from' => $from, 'through' => $through, 'recordedAt' => $recorded];
        });
    }

    /** @return list<array{id:int,from:string,through:string,currency:string,closing:string,sourceReference:string,recordedAt:string,evidenceAt:string}> */
    public function history(Organization $org, User $user, int $entity, int $bank): array
    {
        $this->actor($org, $user);
        BankAccount::query()->ofEntity($org->id, $entity)->whereKey($bank)->firstOrFail();

        return array_values(DB::table('bank_reconciliation_records')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('bank_id', $bank)
            ->orderByDesc('through')->limit(20)->get()->map(static fn (object $r): array => [
                'id' => (int) $r->id, 'from' => (string) $r->from, 'through' => (string) $r->through, 'currency' => (string) $r->currency,
                'closing' => (string) $r->closing, 'sourceReference' => (string) $r->source_reference,
                'recordedAt' => (string) $r->recorded_at, 'evidenceAt' => (string) $r->evidence_at,
            ])->all());
    }

    private function source(string $source): void
    {
        if (trim($source) === '' || mb_strlen($source) > 180) {
            throw ValidationException::withMessages(['source_reference' => __('Enter the complete statement source reference.')]);
        }
    }

    private function actor(Organization $org, User $user): Membership
    {
        $fresh = User::query()->find($user->id);
        abort_unless($fresh !== null && $fresh->hasVerifiedEmail(), 403);
        $actor = $this->access->activeMembership($fresh, $org);
        abort_unless($actor instanceof Membership && $this->access->hasPermission($fresh, $org, 'finance.manage'), 403);

        return $actor;
    }

    /**
     * @param  Preview  $report
     * @return array<string, mixed>
     */
    private function identity(Organization $org, User $user, int $entity, int $bank, string $source, array $report): array
    {
        return ['version' => 1, 'purpose' => 'bank_reconciliation', 'org' => $org->id, 'user' => $user->id, 'entity' => $entity, 'bank' => $bank,
            'from' => $report['from'], 'through' => $report['through'], 'opening' => $report['statement']['opening'], 'closing' => $report['statement']['closing'],
            'source' => hash('sha256', trim($source)), 'fingerprint' => $report['evidence']['fingerprint'] ?? null];
    }

    /** @param Preview $report */
    private function reason(Organization $org, int $bank, string $from, string $through, array $report): ?string
    {
        if (($report['evidence']['fingerprint'] ?? null) === null) {
            return 'evidence_limit';
        }
        $statement = $report['statement'];
        $ledger = $report['ledger'];
        if ($ledger['state'] !== 'available' || $statement['rows'] < 1 || ! Money::isZero($statement['difference']) || ! Money::isZero($ledger['openingGap']) || ! Money::isZero($ledger['closingGap']) || ! Money::isZero($ledger['movementGap']) || $ledger['unmatchedLines'] !== 0 || $report['matches']['matched']['rows'] !== $statement['rows']) {
            return 'unreconciled';
        }
        $history = DB::table('bank_reconciliation_records')->where('organization_id', $org->id)->where('bank_id', $bank);
        if ((clone $history)->where('from', '<=', $through)->where('through', '>=', $from)->exists()) {
            return 'overlap';
        }
        $prior = $history->orderByDesc('through')->first();
        if ($prior !== null) {
            $nextDay = (new \DateTimeImmutable((string) $prior->through))->modify('+1 day')->format('Y-m-d');
            if ((int) $prior->legal_entity_id !== $report['entityId'] || $prior->currency !== $report['bank']['currency'] || $nextDay !== $from || Money::cmp((string) $prior->closing, $statement['opening']) !== 0) {
                return 'continuity';
            }
        }

        return null;
    }
}
