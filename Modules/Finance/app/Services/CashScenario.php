<?php

namespace Modules\Finance\Services;

/**
 * Starting cash comes only from the strict posted bridge, in the entity's currency.
 * The future part is a user scenario, not a schedule of recorded obligations.
 *
 * @phpstan-import-type Reason from PostedCashBridge
 * @phpstan-import-type Projection from CashScenarioProjection
 *
 * @phpstan-type Commitments array{state:'not_included',receivables:'separate_due_register',payables:'no_verified_schedule'}
 * @phpstan-type Scenario array{state:'available',entityId:int,asAt:string,through:string,currency:string,recordedCommitments:Commitments,historical:array{basis:'posted_cash_books',closing:string,accounts:int},projection:Projection}|array{state:'unavailable',entityId:int,asAt:string,through:string,currency:string,recordedCommitments:Commitments,reason:Reason|'currency_changed'}
 */
final class CashScenario
{
    public function __construct(private readonly PostedCashBridge $bridge) {}

    /** @return Scenario */
    public function forEntity(int $organizationId, int $entityId, string $currency, CashScenarioProjection $scenario): array
    {
        // Same-day closing incorporates the available ledger through the agreed cutoff.
        $book = $this->bridge->forEntity($organizationId, $entityId, $scenario->asAt, $scenario->asAt);
        $scope = [
            'entityId' => $entityId, 'asAt' => $scenario->asAt, 'through' => $scenario->through, 'currency' => $currency,
            'recordedCommitments' => ['state' => 'not_included', 'receivables' => 'separate_due_register', 'payables' => 'no_verified_schedule'],
        ];
        if ($book['state'] === 'unavailable') {
            return ['state' => 'unavailable', 'reason' => $book['reason']] + $scope;
        }
        if ($book['currency'] !== $currency) {
            // Entity currency may have changed since the caller assembled its assumptions.
            return ['state' => 'unavailable', 'reason' => 'currency_changed'] + $scope;
        }

        return [
            'state' => 'available',
            'historical' => ['basis' => 'posted_cash_books', 'closing' => $book['closing'], 'accounts' => $book['accounts']],
            'projection' => $scenario->project($book['closing']),
        ] + $scope;
    }
}
