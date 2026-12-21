<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\PriorityContext;

final class NullPipelineSummary implements PipelineSummary
{
    public function summary(int $organizationId): Pipeline
    {
        return new Pipeline;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
