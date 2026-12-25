<?php

namespace Modules\Finance\Services;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use JsonSerializable;
use LogicException;
use Modules\Finance\Models\AutomaticCheckoutExecution;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\OrderInvoiceBinding;

/**
 * Nonserializable proof of the reviewed, already-held organization/authority locks.
 * No caller can construct it from request fields; the only factory performs full current authorization.
 * It cannot cross a connection, committed/rolled-back transaction, or order scope.
 */
final readonly class AutomaticCheckoutExecutionPermit implements JsonSerializable
{
    private function __construct(
        public int $id,
        public int $organization_id,
        public int $order_id,
        public int $seller_id,
        public int $policy_id,
        public int $activationId,
        public int $incomePolicyId,
        public string $issueOn,
        public string $dueOn,
        public string $locale,
        private string $executionBinding,
        private string $policyBinding,
        private string $transactionWitness,
        private int $connectionId,
    ) {}

    public static function authorize(AutomaticCheckoutExecutionAuthority $authority, Organization $org, AutomaticCheckoutExecution $execution): self
    {
        // Mint only at top level: rolling back a child savepoint could otherwise release locks without changing the top-level xid.
        if (DB::transactionLevel() !== 1) {
            self::invalid();
        }
        $policy = $authority->require($org, $execution, $execution->order_id);

        return self::mint($execution, $policy);
    }

    /** Create an exact execution only after the complete authoritative scope check, in its original locked transaction. */
    public static function open(AutomaticCheckoutExecutionAuthority $authority, HostedCheckoutSessionVault $vault, Organization $org, User $buyer, int $orderId): ?self
    {
        if (DB::transactionLevel() !== 1 || Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null
            || AutomaticCheckoutExecution::query()->where('organization_id', $org->id)->where('order_id', $orderId)->exists()
            || OrderInvoiceBinding::query()->where('organization_id', $org->id)->where('order_id', $orderId)->exists()) {
            return null;
        }
        $current = $authority->forBuyer($org, $buyer, $orderId);
        if ($current === null || ! $vault->prepareLookupWitness()) {
            return null;
        }
        $order = $current['order'];
        $policy = $current['policy'];
        $today = now();
        $execution = new AutomaticCheckoutExecution([
            'organization_id' => $org->id, 'policy_id' => $policy->id, 'order_id' => $orderId, 'order_line_id' => $order->lineId,
            'seller_id' => $order->sellerId, 'account_id' => $order->accountId, 'buyer_user_id' => $buyer->id,
            'policy_binding' => $policy->binding, 'snapshot_digest' => $current['snapshotDigest'],
            'purpose' => $order->origin, 'training_seat_digest' => $current['trainingSeatDigest'],
            'issue_date' => $today->toDateString(), 'due_date' => $today->copy()->addDays($policy->due_days)->toDateString(),
            'locale' => $policy->locale, 'prepared_at' => $today,
        ]);
        $execution->forceFill(['binding' => AutomaticCheckoutExecutionEvidence::binding($execution, $order)])->save();

        return self::mint($execution, $policy);
    }

    private static function mint(AutomaticCheckoutExecution $execution, AutomaticCheckoutPolicy $policy): self
    {
        $witness = self::witness();
        if ($witness === null || $policy->binding === null) {
            self::invalid();
        }

        return new self($execution->id, $execution->organization_id, $execution->order_id, $execution->seller_id, $policy->id, $policy->activation_id,
            $policy->income_policy_id, $execution->issue_date->toDateString(), $execution->due_date->toDateString(), $execution->locale,
            $execution->binding, $policy->binding, $witness, spl_object_id(DB::connection()));
    }

    public function assertFor(Organization $org, int $orderId): void
    {
        if ($org->id !== $this->organization_id || $orderId !== $this->order_id || spl_object_id(DB::connection()) !== $this->connectionId
            || self::witness() !== $this->transactionWitness || config('finance-hosted-checkout.automatic_preparation_enabled') !== true
            || config('finance-hosted-checkout.dispatch_enabled') !== true || config('finance-estimates.reviewed_order_invoice_issuance') !== true
            || config('finance-receivable.enabled') !== true || config('finance-provider-capture.enabled') !== true
            || ! DB::table('automatic_checkout_executions as e')->join('automatic_checkout_policies as p', fn ($j) => $j->on('p.organization_id', '=', 'e.organization_id')->on('p.id', '=', 'e.policy_id'))
                ->where('e.organization_id', $org->id)->where('e.id', $this->id)->where('e.binding', $this->executionBinding)
                ->where('p.id', $this->policy_id)->where('p.binding', $this->policyBinding)->where('p.status', 'approved')->whereNull('p.revoked_at')->exists()) {
            self::invalid();
        }
    }

    private static function witness(): ?string
    {
        if (DB::getDriverName() !== 'pgsql' || DB::transactionLevel() === 0) {
            return null;
        }
        // The top-level xid remains stable across nested savepoints, but never across commit/rollback.
        $value = DB::selectOne("SELECT pg_backend_pid()::text || ':' || pg_current_xact_id()::text AS witness");

        return is_string($value->witness ?? null) ? $value->witness : null;
    }

    /** @return array{} */
    public function jsonSerialize(): array
    {
        return [];
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }

    /** @return array<string,mixed> */
    public function __serialize(): array
    {
        throw new LogicException('Automatic checkout execution permit cannot be serialized.');
    }

    /** @param array<string,mixed> $data */
    public function __unserialize(#[\SensitiveParameter] array $data): void
    {
        throw new LogicException('Automatic checkout execution permit cannot be serialized.');
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['policy' => __('Automatic checkout requires a current independently reviewed seller policy.')]);
    }
}
