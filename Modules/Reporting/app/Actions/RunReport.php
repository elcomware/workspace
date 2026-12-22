<?php

namespace Modules\Reporting\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Reporting\Models\Report;
use Modules\Reporting\Models\ReportRun;
use Modules\Reporting\Services\ReportSourceRegistry;

final class RunReport
{
    public function __construct(private readonly ReportSourceRegistry $registry) {}

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{run: ReportRun, series: array<int, array{label: string, value: int}>}
     */
    public function handle(
        Organization $organization,
        Membership $actor,
        Report $report,
        array $parameters = [],
    ): array {
        if ($report->organization_id !== $organization->id || $actor->organization_id !== $organization->id) {
            throw new InvalidArgumentException('Report does not belong to the active organisation.');
        }

        if ($report->scope !== 'organization' && ! ($report->scope === 'private' && $report->owner_id === $actor->id)) {
            throw new InvalidArgumentException('Report scope is not accessible.');
        }

        $series = $this->registry->aggregate($organization, $report->source);

        $run = DB::transaction(static fn (): ReportRun => ReportRun::create([
            'organization_id' => $organization->id,
            'report_id' => $report->id,
            'requested_by' => $actor->id,
            'generated_at' => now(),
            'file_id' => null,
            'parameters' => $parameters,
            'status' => 'completed',
        ]));

        return ['run' => $run, 'series' => $series];
    }
}
