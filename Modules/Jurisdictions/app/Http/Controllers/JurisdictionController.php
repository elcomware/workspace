<?php

namespace Modules\Jurisdictions\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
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
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Jurisdictions\Models\JurisdictionFilingObligation;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Services\JurisdictionCache;

final class JurisdictionController
{
    public function index(
        Request $request,
        Organization $organization,
        JurisdictionPacks $packs,
        AccessControl $access,
    ): Response {
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'finance.manage'), 403);

        $models = JurisdictionPack::query()->get()
            ->sort(static fn (JurisdictionPack $a, JurisdictionPack $b): int => [self::kindOrder($a->kind), mb_strtolower($a->name)] <=> [self::kindOrder($b->kind), mb_strtolower($b->name)])
            ->values();

        $rows = $models->map(fn (JurisdictionPack $pack): array => $this->row($pack))->all();

        $requested = $request->query('pack');
        $requested = is_string($requested) ? $requested : null;
        $selectedCode = null;
        if ($requested !== 'none') {
            if ($requested !== null && $models->contains('code', $requested)) {
                $selectedCode = $requested;
            } elseif ($models->contains('code', 'TG')) {
                $selectedCode = 'TG';
            } elseif ($models->isNotEmpty()) {
                $selectedCode = $models->first()->code;
            }
        }

        $selected = null;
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
            'canVerify' => $access->hasPermission($user, $organization, 'access.manage'),
        ]);
    }

    public function verify(
        Request $request,
        Organization $organization,
        string $code,
        AccessControl $access,
        AuditTrail $audit,
    ): RedirectResponse {
        $user = $request->user();
        abort_unless($user instanceof User && $access->hasPermission($user, $organization, 'access.manage'), 403);

        $data = $request->validate([
            'verified_by' => ['required', 'string', 'max:160'],
        ]);

        $pack = JurisdictionPack::query()->where('code', $code)->firstOrFail();

        $pack->fill([
            'verified_by' => trim((string) $data['verified_by']),
            'verified_at' => now(),
            'status' => 'verified',
        ])->save();

        DB::afterCommit(static fn () => JurisdictionCache::flush());

        /** @var Membership|null $actor */
        $actor = $request->attributes->get('active_membership');
        $audit->record($organization, $actor, 'jurisdiction_pack.verified', 'jurisdiction_pack', $pack->id, [
            'code' => $pack->code,
            'verified_by' => $pack->verified_by,
            'verified_at' => $pack->verified_at?->toIso8601String(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Country rules marked as checked.')]);

        return back();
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
            'status' => $pack->status,
            'verified' => $pack->verified_at !== null,
            'source' => JurisdictionLabels::source($pack->source),
            'verified_by' => $pack->verified_by,
            'verified_at' => $pack->verified_at?->toIso8601String(),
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
