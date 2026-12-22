<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Finance\Services\ReceivablesDue;
use Symfony\Component\HttpFoundation\Response;

final class ReceivablesDueController
{
    public function __invoke(Request $request, Organization $organization, LegalEntities $entities, ReceivablesDue $schedule): Response
    {
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bucket' => ['sometimes', 'required', 'in:upcoming,overdue'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:2000'],
        ]);
        $entity = $entities->find($organization->id, $request->integer('entity'));
        abort_unless($entity !== null && $entity->status === 'active', 404);
        $bucket = $request->string('bucket', 'upcoming')->toString();
        $page = $request->integer('page', 1);
        $today = now()->toDateString();
        $data = $schedule->forEntity($organization->id, $entity->id, $today, $bucket === 'overdue', $page);
        $response = Inertia::render('finance/receivables-due', [
            'organization' => $organization->slug,
            'entity' => ['id' => $entity->id, 'name' => $entity->name],
            'today' => $today,
            'bucket' => $bucket,
            'page' => $page,
            ...$data,
            'hasNext' => $page < 2000 && $data['hasNext'],
            'pageLimit' => $page === 2000 && $data['hasNext'],
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
