<?php

namespace Modules\Access\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Numbering\SchemeSummary;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Numbering\NumberPattern;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Access\Actions\RestoreNumberingDefault;
use Modules\Access\Actions\SaveNumberingScheme;

final class NumberingController
{
    public function index(Request $request, Organization $organization, ReferenceNumbers $numbers, LegalEntities $entities, AccessControl $access): Response
    {
        Gate::authorize('view', $organization);

        $rows = array_map(function (SchemeSummary $scheme): array {
            $availability = $this->availability($scheme->documentType);

            return [
                'id' => $scheme->id,
                'document_type' => $scheme->documentType,
                'label' => __($scheme->label),
                'pattern' => $scheme->pattern,
                'reset' => $scheme->reset,
                'start_at' => $scheme->startAt,
                'legal_entity_id' => $scheme->legalEntityId,
                'legal_entity_name' => $scheme->legalEntityName,
                'per_entity' => $scheme->perEntity,
                'scope_label' => $scheme->scopeLabel === null ? null : __($scheme->scopeLabel),
                'availability' => $availability,
                'next_number' => $availability === 'planned' ? null : $scheme->nextNumber,
                'next_sequence' => $availability === 'planned' ? null : $scheme->nextSequence,
                'next_year_number' => $availability === 'planned' ? null : $scheme->nextYearNumber,
                'samples' => $scheme->samples,
                'used' => $scheme->used,
                'is_default' => $scheme->isDefault,
            ];
        }, $numbers->schemes($organization->id));

        $entityRows = array_map(static fn (LegalEntitySummary $entity): array => [
            'id' => $entity->id,
            'name' => $entity->name,
            'code' => $entity->code ?? '',
            'is_primary' => $entity->isPrimary,
        ], $entities->forOrganization($organization->id));

        return Inertia::render('access/numbering', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
            'canEdit' => Gate::allows('manageOrganisation', $organization),
            'canManageClientCodes' => $request->user() instanceof User && $access->hasPermission($request->user(), $organization, 'sales.accounts.view') && $access->hasPermission($request->user(), $organization, 'sales.accounts.update'),
            'schemes' => $rows,
            'entities' => $entityRows,
        ]);
    }

    public function update(Request $request, Organization $organization, string $documentType, SaveNumberingScheme $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $this->knownType($documentType);

        $data = $request->validate([
            'pattern' => ['required', 'string', 'max:'.NumberPattern::MAX_PATTERN_LENGTH],
            'reset' => ['required', 'string', Rule::in(NumberPattern::RESETS)],
            'start_at' => ['required', 'integer', 'min:1', 'max:99999999'],
            'legal_entity_id' => ['nullable', 'integer'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle(
            $organization,
            $actor,
            $documentType,
            isset($data['legal_entity_id']) ? (int) $data['legal_entity_id'] : null,
            (string) $data['pattern'],
            (string) $data['reset'],
            (int) $data['start_at'],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pattern saved. New records will use it; existing references stay as they are.')]);

        return back();
    }

    public function restore(Request $request, Organization $organization, string $documentType, RestoreNumberingDefault $action): RedirectResponse
    {
        Gate::authorize('manageOrganisation', $organization);
        $this->knownType($documentType);

        $data = $request->validate(['legal_entity_id' => ['nullable', 'integer']]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $documentType, isset($data['legal_entity_id']) ? (int) $data['legal_entity_id'] : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Pattern restored. Existing references stay as they are.')]);

        return back();
    }

    private function availability(string $documentType): string
    {
        return config('numbering.types.'.$documentType.'.availability') === 'planned' ? 'planned' : 'connected';
    }

    private function knownType(string $documentType): void
    {
        abort_unless(is_array(config('numbering.types.'.$documentType)), 404);
        abort_if($this->availability($documentType) === 'planned', 422, __('This numbering rule is not connected to record creation yet.'));
    }
}
