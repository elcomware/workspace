<?php

namespace Modules\Sales\Actions;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Pipeline;
use Modules\Sales\Models\PipelineStage;

final class EnsureDefaultPipeline
{
    /** @var array<int, array{name: string, position: int, probability: string}> */
    private const array DEFAULT_STAGES = [
        ['name' => 'New', 'position' => 1, 'probability' => '10.0000'],
        ['name' => 'Discovery', 'position' => 2, 'probability' => '30.0000'],
        ['name' => 'Proposal', 'position' => 3, 'probability' => '60.0000'],
        ['name' => 'Won', 'position' => 4, 'probability' => '100.0000'],
        ['name' => 'Lost', 'position' => 5, 'probability' => '0.0000'],
    ];

    public function handle(Organization $organization): Pipeline
    {
        return DB::transaction(function () use ($organization): Pipeline {
            $pipeline = Pipeline::query()
                ->where('organization_id', $organization->id)
                ->orderBy('id')
                ->first();

            if (! $pipeline instanceof Pipeline) {
                $pipeline = Pipeline::create([
                    'organization_id' => $organization->id,
                    'name' => 'Standard sales',
                ]);
            }

            if (! PipelineStage::query()
                ->where('organization_id', $organization->id)
                ->where('pipeline_id', $pipeline->id)
                ->exists()) {
                foreach (self::DEFAULT_STAGES as $stage) {
                    PipelineStage::create([
                        'organization_id' => $organization->id,
                        'pipeline_id' => $pipeline->id,
                        'name' => $stage['name'],
                        'position' => $stage['position'],
                        'probability' => $stage['probability'],
                    ]);
                }
            }

            return $pipeline;
        });
    }
}
