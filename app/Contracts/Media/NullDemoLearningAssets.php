<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use App\Models\Organization;

final class NullDemoLearningAssets implements DemoLearningAssets
{
    public function prepare(Organization $organization, Membership $actor): array
    {
        return [];
    }
}
