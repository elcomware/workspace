<?php

namespace Modules\Jurisdictions\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntities;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Jurisdictions\PackAccount;
use App\Contracts\Jurisdictions\PackSummary;
use App\Contracts\Jurisdictions\TaxRate;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\JurisdictionLabels;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Jurisdictions\Actions\RecordJurisdictionReview;
use Modules\Jurisdictions\Models\JurisdictionFilingObligation;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Models\JurisdictionReview;
use Modules\Jurisdictions\Services\JurisdictionReferenceVersion;

final class JurisdictionController
{
    public function index(
        Request $request,
        Organization $organization,
        JurisdictionPacks $packs,
        AccessControl $access,
        LegalEntities $entities,
        JurisdictionReferenceVersion $versions,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'finance.manage'), 403);

        $entityId = $request->query('entity');
        if ($entityId !== null) {
            $request->validate(['entity' => ['required', 'integer', 'min:1']]);
        }
        $entityChoices = $entities->forOrganization($organization->id);
        $requestedEntity = $entityId === null ? null : $request->integer('entity');
        $entity = array_find($entityChoices, static fn (LegalEntitySummary $candidate): bool => $requestedEntity === null
            ? $candidate->isPrimary
            : $candidate->id === $requestedEntity);
        abort_if($entityId !== null && $entity === null, 404);
        $canManageReview = $access->hasPermission($user, $organization, 'access.manage');
        $models = JurisdictionPack::query()->get(['code', 'kind', 'parent_code', 'name', 'country', 'currency', 'framework', 'status', 'source'])
            ->sort(static fn (JurisdictionPack $a, JurisdictionPack $b): int => [self::kindOrder($a->kind), mb_strtolower($a->name)] <=> [self::kindOrder($b->kind), mb_strtolower($b->name)])
            ->values();

        $rows = $models->map(fn (JurisdictionPack $pack): array => $this->row($pack))->all();

        $requested = $request->query('pack');
        $requested = is_string($requested) ? $requested : null;
        $selectedCode = null;
        if ($requested !== 'none') {
            if ($requested !== null && $models->contains('code', $requested)) {
                $selectedCode = $requested;
            } elseif ($entity !== null && $models->contains('code', $entity->packCode)) {
                $selectedCode = $entity->packCode;
            } elseif ($models->contains('code', 'TG')) {
                $selectedCode = 'TG';
            } elseif ($models->isNotEmpty()) {
                $selectedCode = $models->first()->code;
            }
        }

        $selected = null;
        $selectedModel = null;
        if ($selectedCode !== null) {
            $selectedModel = $models->firstWhere('code', $selectedCode);
            if ($selectedModel instanceof JurisdictionPack) {
                $chain = $packs->chain($selectedCode);
                $selected = [
                    'summary' => $this->row($selectedModel),
                    'chain' => array_map(fn (PackSummary $pack): array => [
                        'code' => $pack->code,
                        'kind' => $pack->kind,
                        'parent_code' => $pack->parentCode,
                        'name' => JurisdictionLabels::pack($pack->name),
                        'framework' => $pack->framework,
                        'status' => $pack->status,
                        'verified' => $pack->verified,
                    ], $chain),
                    'accounts' => array_map(fn (PackAccount $account): array => [
                        'code' => $account->code,
                        'name_fr' => $account->nameFr,
                        'name_en' => $account->nameEn,
                        'class' => $account->class,
                        'category' => $account->category,
                        'normal_side' => $account->normalSide,
                        'parent_code' => $account->parentCode,
                        'postable' => $account->postable,
                        'role' => $account->role,
                        'section' => $account->section,
                    ], $packs->accounts($selectedCode)),
                    'taxRates' => array_map(fn (TaxRate $rate): array => [
                        'code' => $rate->code,
                        'name' => JurisdictionLabels::rule($rate->code, $rate->name),
                        'kind' => $rate->kind,
                        'rate' => $rate->rate,
                        'effective_from' => $rate->effectiveFrom,
                    ], $packs->taxRates($selectedCode, now()->toDateString())),
                    'obligations' => $this->obligations($chain),
                    'review' => $entity !== null && self::matches($selectedModel, $entity)
                        ? $this->latestReview($organization->id, $entity->id, $selectedModel->code, $versions)
                        : null,
                ];
            }
        }

        return Inertia::render('jurisdictions/index', [
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'currency' => $organization->currency,
            ],
            'packs' => $rows,
            'selected' => $selected,
            'entity' => $entity === null ? null : self::entity($entity),
            'entities' => array_map(self::entity(...), $entityChoices),
            'canVerify' => $canManageReview,
            'canRecordReview' => $entity !== null && $selectedModel instanceof JurisdictionPack
                && self::matches($selectedModel, $entity) && $canManageReview,
        ]);
    }

    public function verify(
        Request $request,
        Organization $organization,
        string $code,
        AccessControl $access,
        RecordJurisdictionReview $action,
    ): RedirectResponse {
        $user = $request->user();
        $actor = $request->attributes->get('active_membership');
        abort_unless($user instanceof User && $actor instanceof Membership && $actor->user_id === $user->id
            && $access->hasPermission($user, $organization, 'access.manage'), 403);

        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer', 'min:1'],
            'source_reference' => ['required', 'string', 'max:320'],
            'effective_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:effective_from'],
        ]);
        $reference = trim($data['source_reference']);
        if (! self::safeSource($reference)) {
            throw ValidationException::withMessages(['source_reference' => __('Use a short source citation or an HTTPS link without a query, fragment or credentials.')]);
        }
        $action->handle($organization, $actor, $code, [
            'legal_entity_id' => (int) $data['legal_entity_id'],
            'source_reference' => $reference,
            'effective_from' => $data['effective_from'],
            'effective_to' => $data['effective_to'] ?? null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Country rules review recorded.')]);

        return back();
    }

    private static function safeSource(string $reference): bool
    {
        if ($reference === '' || str_contains($reference, '?') || preg_match('/[\p{Cc}\p{Cf}]/u', $reference) !== 0) {
            return false;
        }
        if (! str_contains($reference, '://')) {
            return true;
        }
        $parts = parse_url($reference);

        return $parts !== false && filter_var($reference, FILTER_VALIDATE_URL) !== false
            && ($parts['scheme'] ?? '') === 'https'
            && ! isset($parts['query']) && ! isset($parts['fragment']) && ! isset($parts['user']) && ! isset($parts['pass']);
    }

    private static function matches(JurisdictionPack $pack, LegalEntitySummary $entity): bool
    {
        return $pack->kind === 'country' && $pack->code === $entity->packCode && $pack->country === $entity->country;
    }

    /** @return array{id:int, name:string, country:string, packCode:string} */
    private static function entity(LegalEntitySummary $entity): array
    {
        return ['id' => $entity->id, 'name' => $entity->name, 'country' => $entity->country, 'packCode' => $entity->packCode];
    }

    /** @return array{recordedAt:string, effectiveFrom:string, effectiveTo:?string, sourceReference:string, referenceSource:?string, referenceVersion:string, referenceChanged:bool, intervalState:'current'|'future'|'expired'}|null */
    private function latestReview(int $organizationId, int $entityId, string $pack, JurisdictionReferenceVersion $versions): ?array
    {
        $review = JurisdictionReview::query()->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)
            ->where('pack_code', $pack)->orderByDesc('recorded_at')->orderByDesc('id')->first();
        if ($review === null) {
            return null;
        }
        $today = now()->toDateString();
        $starts = $review->effective_from->toDateString();
        $ends = $review->effective_to?->toDateString();

        return [
            'recordedAt' => $review->recorded_at->toIso8601String(),
            'effectiveFrom' => $starts,
            'effectiveTo' => $ends,
            'sourceReference' => $review->source_reference,
            'referenceSource' => $review->reference_source,
            'referenceVersion' => $review->reference_version,
            'referenceChanged' => $review->reference_version !== $versions->forPack($pack),
            'intervalState' => $today < $starts ? 'future' : ($ends !== null && $today > $ends ? 'expired' : 'current'),
        ];
    }

    /** @return array{code: string, kind: string, parent_code: string|null, name: string, country: string|null, currency: string|null, framework: string, status: string, verified: bool, source: string|null, verified_by: string|null, verified_at: string|null} */
    private function row(JurisdictionPack $pack): array
    {
        return [
            'code' => $pack->code,
            'kind' => $pack->kind,
            'parent_code' => $pack->parent_code,
            'name' => JurisdictionLabels::pack($pack->name),
            'country' => $pack->country,
            'currency' => $pack->currency,
            'framework' => $pack->framework,
            'status' => $pack->referenceStatus(),
            'verified' => false,
            'source' => JurisdictionLabels::source($pack->source),
            'verified_by' => null,
            'verified_at' => null,
        ];
    }

    private static function kindOrder(string $kind): int
    {
        return match ($kind) {
            'framework' => 0,
            'zone' => 1,
            'country' => 2,
            default => 3,
        };
    }

    /**
     * @param  list<PackSummary>  $chain
     * @return list<array{code: string, name: string, authority: string|null, frequency: string, due_rule: string|null, source: string|null, pack_code: string}>
     */
    private function obligations(array $chain): array
    {
        $packCodes = array_map(static fn (PackSummary $pack): string => $pack->code, $chain);
        if ($packCodes === []) {
            return [];
        }

        $rank = array_flip(array_reverse($packCodes));
        $rows = JurisdictionFilingObligation::query()->whereIn('pack_code', $packCodes)->get();
        $ordered = $rows->sortBy(static fn (JurisdictionFilingObligation $row): int => $rank[$row->pack_code] ?? PHP_INT_MAX);

        $map = [];
        foreach ($ordered as $row) {
            $map[$row->code] = [
                'code' => $row->code,
                'name' => JurisdictionLabels::rule($row->code, $row->name),
                'authority' => $row->authority,
                'frequency' => $row->frequency,
                'due_rule' => $row->due_rule,
                'source' => JurisdictionLabels::source($row->source),
                'pack_code' => $row->pack_code,
            ];
        }

        uksort($map, static fn (string $a, string $b): int => strnatcmp($a, $b));

        return array_values($map);
    }
}
