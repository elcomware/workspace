<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Finance\Services\DraftInvoiceTaxEstimates;
use Modules\Finance\Services\ReviewedDraftInvoiceTaxEstimates;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReviewedDraftInvoiceTaxEstimateController
{
    public function __construct(private readonly ReviewedDraftInvoiceTaxEstimates $estimates) {}

    public function policy(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');

        $request->validate(['calendar_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01', 'before_or_equal:9998-12-31']]);

        return self::respond($this->estimates->policyState(
            $organization, $actor, $this->entity($request), $version,
            $request->filled('calendar_date') ? $request->string('calendar_date')->toString() : null,
        ));
    }

    public function activate(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');
        $entity = $this->entity($request);
        $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        return self::write(fn (): array => ['activation' => $this->estimates->activate(
            $organization, $actor, $entity, $version, $request->string('starts_on')->toString(), $request->string('ends_on')->toString(),
        )]);
    }

    public function revoke(Request $request, Organization $organization, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');

        return self::respond(['activation' => $this->estimates->revoke($organization, $actor, $this->entity($request), $version)]);
    }

    public function history(Request $request, Organization $organization, int $invoice): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'finance.manage');
        $request->validate([
            'before' => ['sometimes', 'required', 'integer', 'min:1'],
            'calendar_date' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01', 'before_or_equal:9998-12-31'],
            'fiscal_year_starts_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);

        if ($request->filled('calendar_date')) {
            return self::respond(['fiscalYear' => $this->estimates->invoiceCalendar(
                $organization, $actor, $this->entity($request), $invoice, $request->string('calendar_date')->toString(),
            )]);
        }

        return self::respond($this->estimates->history(
            $organization, $actor, $this->entity($request), $invoice,
            $request->has('before') ? $request->integer('before') : null,
            $request->has('fiscal_year_starts_on') ? $request->string('fiscal_year_starts_on')->toString() : null,
        ));
    }

    public function store(Request $request, Organization $organization, int $invoice): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'finance.manage');
        $entity = $this->entity($request);
        $request->validate([
            'treatment' => ['required', Rule::in(DraftInvoiceTaxEstimates::TREATMENTS)],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);

        return self::write(fn (): array => ['internalDraftOnly' => true, 'estimate' => $this->estimates->estimate(
            $organization, $actor, $entity, $invoice, $request->string('treatment')->toString(), $request->string('assessment_date')->toString(),
        )]);
    }

    private function actor(Request $request, Organization $organization, string $permission): Membership
    {
        // Do not let an unauthorized caller infer version or constraint state through validation.
        $actor = $request->attributes->get('active_membership');
        $user = $request->user();
        abort_unless($actor instanceof Membership && $user instanceof User && $actor->user_id === $user->id, 403);

        return $this->estimates->manager($organization, $actor, $permission);
    }

    private function entity(Request $request): int
    {
        $request->validate(['entity' => ['required', 'integer', 'min:1']]);

        return $request->integer('entity');
    }

    /** @param callable():array<string,mixed> $action */
    private static function write(callable $action): JsonResponse
    {
        try {
            return self::respond($action(), 201);
        } catch (HttpException $exception) {
            if ($exception->getStatusCode() !== 409 || ! in_array($exception->getMessage(), ['disabled', 'requires_postgresql'], true)) {
                throw $exception;
            }

            return self::respond(['internalDraftOnly' => true, 'reason' => $exception->getMessage()], 409);
        }
    }

    /** @param array<string,mixed> $payload */
    private static function respond(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }
}
