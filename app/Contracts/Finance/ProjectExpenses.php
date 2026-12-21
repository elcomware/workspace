<?php

namespace App\Contracts\Finance;

interface ProjectExpenses
{
    /** @return iterable<object{project_id:int,day:string,amount:numeric-string|float|int,title:?string}> */
    public function daily(int $organizationId, ?int $detailProject = null): iterable;
}
