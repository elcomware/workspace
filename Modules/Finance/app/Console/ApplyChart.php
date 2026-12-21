<?php

namespace Modules\Finance\Console;

use App\Contracts\Access\LegalEntities;
use App\Models\Organization;
use Illuminate\Console\Command;
use Modules\Finance\Actions\ApplyChartOfAccounts;

/** Applies the country chart of accounts to every legal entity (or one organisation or entity). Safe to run again. */
final class ApplyChart extends Command
{
    protected $signature = 'finance:apply-chart {--organization= : Only this organisation id} {--entity= : Only this legal entity id}';

    protected $description = 'Apply the chart of accounts of each legal entity\'s country pack to its books';

    public function handle(LegalEntities $entities, ApplyChartOfAccounts $apply): int
    {
        $query = Organization::query()->orderBy('id');
        if ($this->option('organization') !== null) {
            $query->whereKey((int) $this->option('organization'));
        }

        foreach ($query->get() as $organization) {
            foreach ($entities->forOrganization($organization->id) as $entity) {
                if ($this->option('entity') !== null && $entity->id !== (int) $this->option('entity')) {
                    continue;
                }
                $result = $apply->handle($organization, $entity->id);
                $this->line($organization->name.' · '.$entity->name.': '.$result['created'].' created, '.$result['updated'].' updated, '.count($result['outside']).' outside the chart');
            }
        }

        return self::SUCCESS;
    }
}
