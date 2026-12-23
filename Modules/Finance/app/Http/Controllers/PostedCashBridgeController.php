<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\AccountingYearNotRecorded;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FiscalCalendar;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\PostedCashBridge;
use Symfony\Component\HttpFoundation\Response;

final class PostedCashBridgeController
{
    public function __construct(private readonly FinanceEntities $entities, private readonly PostedCashBridge $bridge, private readonly FiscalCalendar $calendar) {}

    public function __invoke(Request $request, Organization $organization): Response
    {
        abort_unless($request->attributes->get('active_membership') instanceof Membership, 404);
        try {
            $request->validate([
                'entity' => ['required', 'integer', 'min:1'],
                'from' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
                'to' => ['sometimes', 'required', 'date_format:Y-m-d', 'after_or_equal:0002-01-01'],
            ]);
            $entity = $this->entities->current($request, $organization);
            $today = now()->toDateString();
            $to = $request->string('to')->toString() ?: $today;
            if ($to > $today) {
                throw ValidationException::withMessages(['to' => __('The report end date cannot be in the future.')]);
            }
            $from = $request->string('from')->toString() ?: $this->calendar->reportStart($organization->id, $entity->id, $to, $entity->fiscalYearStartMonth);
            $report = $this->bridge->forEntity($organization->id, $entity->id, $from, $to);

            return response()->json($report, headers: ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        } catch (InvalidLedgerRange|AccountingYearNotRecorded $error) {
            $response = $error->render($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        }
    }
}
