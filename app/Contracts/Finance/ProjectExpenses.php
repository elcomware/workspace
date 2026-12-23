<?php

namespace App\Contracts\Finance;

interface ProjectExpenses
{
    /** @return iterable<object{project_id:int,day:string,amount:numeric-string|float|int,title:?string}> */
    public function daily(int $organizationId, ?int $detailProject = null): iterable;

    /**
     * @param  list<int>  $projectIds
     * @return iterable<object{project_id:int,day:string,amount:numeric-string|float|int,title:?string}>
     */
    public function dailyForProjects(int $organizationId, array $projectIds, ?int $detailProject = null): iterable;
}
