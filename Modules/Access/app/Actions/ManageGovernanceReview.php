<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\LegalEntities;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ManageGovernanceReview
{
    public function __construct(private readonly LegalEntities $entities, private readonly AccessControl $access, private readonly AuditTrail $audit) {}

    public function create(Organization $org, Membership $actor, int $entity, string $title, string $effective, string $due, ?string $source): int
    {
        return DB::transaction(function () use ($org, $actor, $entity, $title, $effective, $due, $source): int {
            $this->authorizeAndLock($org, $actor, $entity);
            $this->dates($effective, $due);
            $this->authorizeCurrent($org, $actor);
            $id = (int) DB::table('governance_review_items')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'title' => trim($title), 'created_by' => $actor->id, 'created_at' => now()]);
            $this->append($org, $actor, $entity, $id, 1, $effective, $due, $source);
            $this->audit->record($org, $actor, 'governance.review.created', 'governance_review_item', $id, ['entity_id' => $entity, 'due_on' => $due]);

            return $id;
        });
    }

    public function reschedule(Organization $org, Membership $actor, int $entity, int $itemId, int $base, string $effective, string $due, ?string $source, bool $baseWithdrawn = false): void
    {
        DB::transaction(function () use ($org, $actor, $entity, $itemId, $base, $effective, $due, $source, $baseWithdrawn): void {
            $this->authorizeAndLock($org, $actor, $entity);
            $this->lockItem($org, $entity, $itemId);
            $latest = $this->revisions($org, $entity, $itemId)->orderByDesc('version')->first();
            if ($latest === null || (int) $latest->id !== $base || $this->completed($org, $entity, $itemId)
                || $this->withdrawals($org, $entity, $itemId)->where('revision_id', $base)->exists() !== $baseWithdrawn) {
                throw ValidationException::withMessages(['base_revision_id' => __('The review changed or is already complete.')]);
            }
            $this->dates($effective, $due);
            $live = $this->liveRevisions($org, $entity, $itemId)->orderByDesc('version')->first();
            if ($live !== null && ($live->effective_on > today()->toDateString() || $effective <= $live->effective_on)) {
                throw ValidationException::withMessages(['effective_on' => __('Choose a later effective date; resolve the scheduled revision first.')]);
            }
            $this->authorizeCurrent($org, $actor);
            $this->append($org, $actor, $entity, $itemId, (int) $latest->version + 1, $effective, $due, $source);
            $this->audit->record($org, $actor, 'governance.review.rescheduled', 'governance_review_item', $itemId, ['entity_id' => $entity, 'due_on' => $due]);
        });
    }

    public function withdraw(Organization $org, Membership $actor, int $entity, int $itemId, int $revisionId): void
    {
        DB::transaction(function () use ($org, $actor, $entity, $itemId, $revisionId): void {
            $this->authorizeAndLock($org, $actor, $entity);
            $this->lockItem($org, $entity, $itemId);
            $pending = $this->liveRevisions($org, $entity, $itemId)->orderByDesc('version')->first();
            if ($pending === null || (int) $pending->id !== $revisionId || $pending->effective_on <= today()->toDateString()
                || $this->completed($org, $entity, $itemId)) {
                throw ValidationException::withMessages(['revision_id' => __('The scheduled revision changed or can no longer be withdrawn.')]);
            }
            $this->authorizeCurrent($org, $actor);
            $this->withdrawals($org, $entity, $itemId)->insert([
                'organization_id' => $org->id, 'legal_entity_id' => $entity, 'item_id' => $itemId, 'revision_id' => $revisionId,
                'withdrawn_by' => $actor->id, 'withdrawn_at' => now(),
            ]);
            $this->audit->record($org, $actor, 'governance.review.revision_withdrawn', 'governance_review_item', $itemId, ['entity_id' => $entity, 'revision_id' => $revisionId]);
        });
    }

    public function complete(Organization $org, Membership $actor, int $entity, int $itemId, int $revisionId): void
    {
        DB::transaction(function () use ($org, $actor, $entity, $itemId, $revisionId): void {
            $this->authorizeAndLock($org, $actor, $entity);
            $this->lockItem($org, $entity, $itemId);
            $effective = $this->liveRevisions($org, $entity, $itemId)->where('effective_on', '<=', today()->toDateString())->orderByDesc('version')->first();
            if ($effective === null || (int) $effective->id !== $revisionId || $this->completed($org, $entity, $itemId)) {
                throw ValidationException::withMessages(['revision_id' => __('The effective review changed or is already complete.')]);
            }
            $this->authorizeCurrent($org, $actor);
            DB::table('governance_review_completions')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'item_id' => $itemId, 'revision_id' => $revisionId, 'completed_by' => $actor->id, 'completed_at' => now()]);
            $this->audit->record($org, $actor, 'governance.review.completed', 'governance_review_item', $itemId, ['entity_id' => $entity, 'revision_id' => $revisionId]);
        });
    }

    private function authorizeAndLock(Organization $org, Membership $actor, int $entity): void
    {
        $this->authorizeCurrent($org, $actor);
        $row = $this->entities->lock($org->id, $entity);
        abort_unless($row !== null && $row->id === $entity, 404);
        if ($row->status !== 'active') {
            throw ValidationException::withMessages(['entity' => __('Choose an active legal entity.')]);
        }
    }

    private function authorizeCurrent(Organization $org, Membership $actor): void
    {
        abort_unless($actor->organization_id === $org->id, 403);
        $member = Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)
            ->where('user_id', $actor->user_id)->where('status', 'active')->first();
        $user = $member === null ? null : User::query()->find($member->user_id);
        abort_unless($member !== null && $user !== null && $user->hasVerifiedEmail()
            && in_array('access.manage', $this->access->effectivePermissionCodes($member), true), 403);
    }

    private function lockItem(Organization $org, int $entity, int $item): void
    {
        abort_unless(DB::table('governance_review_items')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('id', $item)->lockForUpdate()->first() !== null, 404);
    }

    private function dates(string $effective, string $due): void
    {
        foreach (['effective_on' => $effective, 'due_on' => $due] as $key => $value) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if ($date === false || $date->format('Y-m-d') !== $value || $value < '0001-01-01' || $value > '9999-12-31') {
                throw ValidationException::withMessages([$key => __('Enter a valid date.')]);
            }
        }
        if ($effective < today()->toDateString()) {
            throw ValidationException::withMessages(['effective_on' => __('Choose today or a future effective date.')]);
        }
        if ($due < $effective) {
            throw ValidationException::withMessages(['due_on' => __('Due date must not precede the effective date.')]);
        }
    }

    private function revisions(Organization $org, int $entity, int $item): Builder
    {
        return DB::table('governance_review_revisions')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('item_id', $item);
    }

    private function withdrawals(Organization $org, int $entity, int $item): Builder
    {
        return DB::table('governance_review_withdrawals')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('item_id', $item);
    }

    private function liveRevisions(Organization $org, int $entity, int $item): Builder
    {
        return $this->revisions($org, $entity, $item)->whereNotIn('id', $this->withdrawals($org, $entity, $item)->select('revision_id'));
    }

    private function completed(Organization $org, int $entity, int $item): bool
    {
        return DB::table('governance_review_completions')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('item_id', $item)->exists();
    }

    private function append(Organization $org, Membership $actor, int $entity, int $item, int $version, string $effective, string $due, ?string $source): void
    {
        DB::table('governance_review_revisions')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entity, 'item_id' => $item, 'version' => $version, 'effective_on' => $effective, 'due_on' => $due, 'source_reference' => $source, 'recorded_by' => $actor->id, 'recorded_at' => now()]);
    }
}
