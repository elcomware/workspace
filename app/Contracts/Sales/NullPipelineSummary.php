<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\PriorityContext;

final class NullPipelineSummary implements PipelineSummary
{
    public function summary(int $organizationId): Pipeline
    {
        return new Pipeline;
    }

    public function summaryScoped(int $organizationId, bool $pipeline, bool $proposals): Pipeline
    {
        return new Pipeline;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
