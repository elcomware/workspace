<?php

namespace Modules\Access\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class EntityAccountingHistory
{
    /** @return array{data:list<array{id:int,name:string}>,currentPage:int,lastPage:int} */
    public function archived(int $organizationId, int $page): array
    {
        $results = DB::table('legal_entities as e')->where('e.organization_id', $organizationId)->where('e.status', 'archived')
            ->whereExists(static fn (Builder $query) => $query->selectRaw('1')->from('entity_accounting_year_windows as y')
                ->whereColumn('y.organization_id', 'e.organization_id')->whereColumn('y.legal_entity_id', 'e.id'))
            ->orderBy('e.name')->orderBy('e.id')->paginate(20, ['e.id', 'e.name'], 'archived_page', $page);

        return [
            'data' => array_values($results->through(static fn (stdClass $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])->items()),
            'currentPage' => $results->currentPage(), 'lastPage' => $results->lastPage(),
        ];
    }

    /** @return array{windows:array{data:list<array{start:string,end:string}>,currentPage:int,lastPage:int},lookup:?array{date:string,window:?array{start:string,end:string}}} */
    public function forEntity(int $organizationId, int $entityId, ?string $date, int $page): array
    {
        $scope = DB::table('entity_accounting_year_windows')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId);
        $columns = ['starts_on', 'ends_on'];
        $rows = (clone $scope)->orderByDesc('starts_on')->paginate(20, $columns, 'page', $page);
        $match = $date === null ? null : $scope->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)->orderByDesc('starts_on')->first($columns);

        return [
            'windows' => [
                'data' => array_values($rows->through(self::window(...))->items()),
                'currentPage' => $rows->currentPage(), 'lastPage' => $rows->lastPage(),
            ],
            'lookup' => $date === null ? null : ['date' => $date, 'window' => $match === null ? null : self::window($match)],
        ];
    }

    /** @return array{start:string,end:string} */
    private static function window(stdClass $row): array
    {
        return ['start' => (string) $row->starts_on, 'end' => (string) $row->ends_on];
    }
}
