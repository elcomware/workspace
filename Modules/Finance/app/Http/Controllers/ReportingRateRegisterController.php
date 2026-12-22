<?php

namespace Modules\Finance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Finance\Services\ReportingRateRegister;

final class ReportingRateRegisterController
{
    public function index(Request $request, Organization $organization, ReportingRateRegister $register): Response
    {
        $request->validate([
            'entity' => ['sometimes', 'required', 'integer', 'min:1'],
            'entry' => ['sometimes', 'required', 'integer', 'min:1'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
            'history_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:100000'],
        ]);

        return Inertia::render('finance/reporting-rates', [
            'organization' => $organization->slug,
            'today' => today()->toDateString(),
            ...$register->table(
                $organization, $this->actor($request),
                $request->has('entity') ? $request->integer('entity') : null,
                $request->has('entry') ? $request->integer('entry') : null,
                $request->integer('page', 1), $request->integer('history_page', 1),
            ),
        ]);
    }

    public function store(Request $request, Organization $organization, ReportingRateRegister $register): RedirectResponse
    {
        $this->validateInput($request, ['quote_currency' => ['required', 'string', 'size:3'], 'rate_on' => ['required', 'date_format:Y-m-d']]);
        $entity = $request->integer('entity');
        $entry = $register->record(
            $organization, $this->actor($request), $entity, $request->string('quote_currency')->toString(),
            $request->string('rate_on')->toString(), $request->string('rate')->toString(), $request->string('source_reference')->toString(),
        );

        return $this->backToEntry($organization, $entity, $entry);
    }

    public function correct(Request $request, Organization $organization, int $entry, ReportingRateRegister $register): RedirectResponse
    {
        $this->validateInput($request, ['expected_version_id' => ['required', 'integer', 'min:1'], 'quote_currency' => ['prohibited'], 'rate_on' => ['prohibited']]);
        $entity = $request->integer('entity');
        $register->correct(
            $organization, $this->actor($request), $entity, $entry, $request->integer('expected_version_id'),
            $request->string('rate')->toString(), $request->string('source_reference')->toString(),
        );

        return $this->backToEntry($organization, $entity, $entry);
    }

    private function actor(Request $request): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership && $request->user()?->id === $actor->user_id, 403);

        return $actor;
    }

    /** @param array<string, list<string>> $specific */
    private function validateInput(Request $request, array $specific): void
    {
        $request->validate($specific + [
            'entity' => ['required', 'integer', 'min:1'], 'rate' => ['required', 'string', 'max:25'],
            'source_reference' => ['required', 'string', 'max:320'],
            'purpose' => ['prohibited'], 'base_currency' => ['prohibited'],
        ]);
    }

    private function backToEntry(Organization $org, int $entity, int $entry): RedirectResponse
    {
        return redirect()->route('finance.reporting-rates.index', ['organization' => $org->slug, 'entity' => $entity, 'entry' => $entry]);
    }
}
