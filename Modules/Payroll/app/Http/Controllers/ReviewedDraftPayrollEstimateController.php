<?php

namespace Modules\Payroll\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\FinancialConfigurationKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payroll\Services\ReviewedDraftPayrollEstimates;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class ReviewedDraftPayrollEstimateController
{
    public function __construct(private readonly ReviewedDraftPayrollEstimates $estimates) {}

    public function state(Request $request, Organization $organization, string $kind, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');

        return self::respond($this->estimates->state($organization, $actor, $this->entity($request), self::kind($kind), $version));
    }

    public function activate(Request $request, Organization $organization, string $kind, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');
        $entity = $this->entity($request);
        $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
        ]);

        return self::write(fn (): array => ['activation' => $this->estimates->activate(
            $organization, $actor, $entity, self::kind($kind), $version, $request->string('starts_on')->toString(), $request->string('ends_on')->toString(),
        )]);
    }

    public function revoke(Request $request, Organization $organization, string $kind, int $version): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'access.manage');

        return self::respond(['activation' => $this->estimates->revoke($organization, $actor, $this->entity($request), self::kind($kind), $version)]);
    }

    public function history(Request $request, Organization $organization, int $contract): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'payroll.manage');
        $request->validate([
            'before' => ['sometimes', 'required', 'integer', 'min:1'],
            'fiscal_year_starts_on' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);

        return self::respond($this->estimates->history(
            $organization, $actor, $this->entity($request), $contract,
            $request->has('before') ? $request->integer('before') : null,
            $request->has('fiscal_year_starts_on') ? $request->string('fiscal_year_starts_on')->toString() : null,
        ));
    }

    public function store(Request $request, Organization $organization, int $contract): JsonResponse
    {
        $actor = $this->actor($request, $organization, 'payroll.manage');
        $entity = $this->entity($request);
        $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_-]*$/D'],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
        ]);

        return self::write(fn (): array => ['internalDraftOnly' => true, 'estimate' => $this->estimates->estimate(
            $organization, $actor, $entity, $contract, strtolower($request->string('code')->toString()), $request->string('assessment_date')->toString(),
        )]);
    }

    private function actor(Request $request, Organization $organization, string $permission): Membership
    {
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

    private static function kind(string $kind): FinancialConfigurationKind
    {
        return match ($kind) {
            'employers' => FinancialConfigurationKind::PayrollEmployer,
            'parameters' => FinancialConfigurationKind::Payroll,
            default => abort(404),
        };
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
