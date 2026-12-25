<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/** Fixed, original learning demonstration assets; never accepts caller-provided file paths. */
#[Bind(NullDemoLearningAssets::class)]
interface DemoLearningAssets
{
    /** @return array<string,int> Fixture name to canonical private media item. */
    public function prepare(Organization $organization, Membership $actor): array;
}
