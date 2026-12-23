<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** A questionnaire cycle is separate from the existing annual appraisal workflow. */
final class CreateQuestionnaireCycle
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly AuditTrail $audit) {}

    /** @param array<string,mixed> $data */
    public function handle(Organization $org, Membership $actor, array $data): ReviewCycle
    {
        $this->authorizer->manager($org, $actor);
        $valid = Validator::make($data, ['name' => ['required', 'string', 'max:120'], 'starts' => ['required', 'date_format:Y-m-d'], 'ends' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts']])->validate();
        $name = trim($valid['name']);

        return DB::transaction(function () use ($org, $actor, $valid, $name): ReviewCycle {
            // Serialize cycle creation even across different authorised managers.
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            $manager = $this->authorizer->manager($org, $actor);
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->where('name', $name)
                ->whereDate('starts', $valid['starts'])->whereDate('ends', $valid['ends'])->first()
                ?? ReviewCycle::create(['organization_id' => $org->id, 'workflow' => 'questionnaire', 'name' => $name, 'starts' => $valid['starts'], 'ends' => $valid['ends'],
                    'status' => 'open', 'annual_plan_id' => null, 'year' => (int) substr($valid['starts'], 0, 4)]);
            if ($cycle->wasRecentlyCreated) {
                $this->audit->record($org, $manager, 'performance.questionnaire.cycle_created', 'review_cycle', $cycle->id, ['name' => $name]);
            }

            return $cycle;
        }, 3);
    }
}
