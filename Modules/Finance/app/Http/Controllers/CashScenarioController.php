<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Finance\Services\CashScenario;
use Modules\Finance\Services\CashScenarioProjection;

final class CashScenarioController
{
    public function __invoke(Request $request, Organization $organization, LegalEntities $entities, CashScenario $calculator): JsonResponse
    {
        $today = now()->toDateString();
        try {
            $request->validate([
                'entity' => ['required', 'integer', 'min:1'],
                'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
                'as_at' => ['required', 'date_format:Y-m-d'],
                'through' => ['required', 'date_format:Y-m-d', 'after:as_at', 'before_or_equal:'.now()->addDays(CashScenarioProjection::MAX_DAYS)->toDateString()],
                'assumptions' => ['present', 'array', 'list', 'max:'.CashScenarioProjection::MAX_ASSUMPTIONS],
                'assumptions.*' => ['required', 'array:date,direction,amount,label'],
                'assumptions.*.date' => ['required', 'date_format:Y-m-d', 'after:as_at', 'before_or_equal:through'],
                'assumptions.*.direction' => ['required', 'in:inflow,outflow'],
                'assumptions.*.amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,4})?$/D'],
                'assumptions.*.label' => ['sometimes', 'nullable', 'string', 'max:120'],
            ]);
            $entity = $entities->find($organization->id, $request->integer('entity'));
            abort_unless($entity !== null && $entity->status === 'active', 404);
            if ($request->string('as_at')->toString() !== $today) {
                throw ValidationException::withMessages(['as_at' => __('Refresh the scenario to use today’s posted cash.')]);
            }
            if ($request->string('currency')->toString() !== $entity->currency) {
                throw ValidationException::withMessages(['currency' => __('The entity currency has changed. Check the scenario amounts.')]);
            }
            try {
                $scenario = new CashScenarioProjection($today, $request->string('through')->toString(), $request->array('assumptions'));
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['assumptions' => __('Check the scenario dates and enter positive amounts with up to four decimal places.')]);
            }

            return response()->json($calculator->forEntity($organization->id, $entity->id, $entity->currency, $scenario), headers: ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        }
    }
}
