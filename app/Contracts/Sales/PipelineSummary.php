<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\PrioritySource;
use Illuminate\Container\Attributes\Bind;

/**
 * Read model of the sales pipeline for dashboards and reports.
 *
 * `summary()` returns open / won enquiries and proposals awaiting a client
 * decision. As a priority source it contributes enquiry follow-ups and draft
 * or shared proposals to members holding the respective Sales resource read permission.
 * Implemented by the Sales module.
 */
#[Bind(NullPipelineSummary::class)]
interface PipelineSummary extends PrioritySource
{
    public function summary(int $organizationId): Pipeline;

    /** User-facing projection only queries the independently authorized resource summaries. */
    public function summaryScoped(int $organizationId, bool $pipeline, bool $proposals): Pipeline;
}
