<?php

namespace Modules\Access\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\PackSummary;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\JurisdictionLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\ArchiveLegalEntity;
use Modules\Access\Actions\CreateLegalEntity;
use Modules\Access\Actions\MakePrimaryLegalEntity;
use Modules\Access\Actions\UpdateLegalEntity;
use Modules\Access\Models\LegalEntity;
use Modules\Access\Services\EntityAccountingCalendarReadModel;

final class LegalEntityController
{
    public function index(Organization $organization, LegalEntities $entities, JurisdictionPacks $packs, EntityAccountingCalendarReadModel $accounting): Response
    {
        Gate::authorize('manageEntities', $organization);

        $active = $entities->forOrganization($organization->id);
        $byEntity = $accounting->forEntities($organization->id, $active, now()->toDateString());
        $rows = array_map(fn (LegalEntitySummary $entity): array => [
            'id' => $entity->id,
            'name' => $entity->name,
            'legal_form' => $entity->legalForm,
            'country' => $entity->country,
            'currency' => $entity->currency,
            'pack_code' => $entity->packCode,
            'fiscal_year_start_month' => $entity->fiscalYearStartMonth,
            'accounting_calendar' => [
                'state' => $byEntity[$entity->id]['state'], 'current' => $byEntity[$entity->id]['current'],
            ],
            'tax_id' => $entity->taxId,
            'registration_number' => $entity->registrationNumber,
            'is_primary' => $entity->isPrimary,
            'address' => $entity->address,
        ], $active);

        $countries = array_map(fn (PackSummary $pack): array => [
            'code' => $pack->code,
            'name' => JurisdictionLabels::pack($pack->name),
            'currency' => $pack->currency,
            'framework' => $pack->framework,
            'status' => $pack->status,
            'verified' => $pack->verified,
        ], $packs->countries());

        return Inertia::render('access/entities', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'entities' => $rows,
            'countries' => $countries,
            'legalForms' => LegalEntity::LEGAL_FORMS,
            'canManageCalendars' => Gate::allows('manageOrganisation', $organization),
        ]);
    }

    public function store(Request $request, Organization $organization, CreateLegalEntity $action): RedirectResponse
    {
        Gate::authorize('manageEntities', $organization);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'legal_form' => ['required', 'string', Rule::in(LegalEntity::LEGAL_FORMS)],
            'country' => ['required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'fiscal_year_start_month' => ['nullable', 'integer', 'between:1,12'],
            'tax_id' => ['nullable', 'string', 'max:40'],
            'registration_number' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:300'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $entity = $action->handle($organization, $actor, [
            'name' => (string) $data['name'],
            'legal_form' => (string) $data['legal_form'],
            'country' => (string) $data['country'],
            'currency' => isset($data['currency']) ? (string) $data['currency'] : null,
            'fiscal_year_start_month' => isset($data['fiscal_year_start_month']) ? (int) $data['fiscal_year_start_month'] : 1,
            'tax_id' => $data['tax_id'] ?? null,
            'registration_number' => $data['registration_number'] ?? null,
            'address' => $data['address'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Legal entity added.')]);

        return to_route('access.entities.index', ['organization' => $organization, 'open' => $entity->id]);
    }

    public function update(Request $request, Organization $organization, LegalEntity $legalEntity, UpdateLegalEntity $action): RedirectResponse
    {
        Gate::authorize('manageEntities', $organization);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'legal_form' => ['sometimes', 'required', 'string', Rule::in(LegalEntity::LEGAL_FORMS)],
            'country' => ['sometimes', 'required', 'string', 'size:2', 'regex:/^[A-Za-z]{2}$/'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'fiscal_year_start_month' => ['sometimes', 'nullable', 'integer', 'between:1,12'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:40'],
            'registration_number' => ['sometimes', 'nullable', 'string', 'max:60'],
            'address' => ['sometimes', 'nullable', 'string', 'max:300'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $legalEntity, $data);

        return back();
    }

    public function archive(Request $request, Organization $organization, LegalEntity $legalEntity, ArchiveLegalEntity $action): RedirectResponse
    {
        Gate::authorize('manageEntities', $organization);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $legalEntity);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Legal entity archived.')]);

        return to_route('access.entities.index', ['organization' => $organization]);
    }

    public function primary(Request $request, Organization $organization, LegalEntity $legalEntity, MakePrimaryLegalEntity $action): RedirectResponse
    {
        Gate::authorize('manageEntities', $organization);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $legalEntity);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Primary legal entity updated.')]);

        return back();
    }
}
