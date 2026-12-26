<?php

namespace Modules\Portal\Queries;

use App\Contracts\Portal\ClientAccountRecordSource;
use App\Models\Organization;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ClientAccountRegister
{
    private function records(int $organization): Builder
    {
        $records = DB::table('portal_access')->where('organization_id', $organization)->selectRaw("user_id, project_id as record_id, 'project' as source")
            ->union(DB::table('commerce_buyer_bindings')->where('organization_id', $organization)->whereNotNull('user_id')->selectRaw("user_id, order_id as record_id, 'purchase' as source"))
            ->union(DB::table('commerce_verified_intents')->where('organization_id', $organization)->whereNotNull('buyer_user_id')->whereNotNull('consumed_order_id')->selectRaw("buyer_user_id as user_id, consumed_order_id as record_id, 'purchase' as source"));
        foreach (app()->tagged(ClientAccountRecordSource::TAG) as $source) {
            if ($source instanceof ClientAccountRecordSource) {
                foreach ($source->records($organization) as $query) {
                    $records->union($query);
                }
            }
        }

        return DB::query()->fromSub($records, 'records')
            ->select('user_id')
            ->selectRaw("SUM(CASE WHEN source = 'project' THEN 1 ELSE 0 END) as projects, SUM(CASE WHEN source = 'purchase' THEN 1 ELSE 0 END) as purchases, SUM(CASE WHEN source = 'learning' THEN 1 ELSE 0 END) as learning")
            ->groupBy('user_id');
    }

    public function hasAssociation(Organization $organization, int $userId): bool
    {
        return DB::query()->fromSub($this->records($organization->id), 'client')->where('user_id', $userId)->exists();
    }

    /** @return array<string,mixed> */
    public function read(Organization $organization, string $search, string $source, int $page, ?int $client): array
    {
        $base = DB::query()->fromSub($this->records($organization->id), 'client')->join('users as u', 'u.id', '=', 'client.user_id');
        $stats = (clone $base)->selectRaw('count(*) as clients, sum(case when client.projects > 0 then 1 else 0 end) as projects, sum(case when client.purchases > 0 then 1 else 0 end) as purchases, sum(case when client.learning > 0 then 1 else 0 end) as learning')->first();
        $base->select(['u.id', 'u.name', 'u.email', 'u.email_verified_at', 'client.projects', 'client.purchases', 'client.learning']);
        $filtered = (clone $base)->when($search !== '', fn ($q) => $q->where(fn ($f) => $f->whereLike('u.name', '%'.$search.'%')->orWhereLike('u.email', '%'.$search.'%')));
        if (in_array($source, ['projects', 'purchases', 'learning'], true)) {
            $filtered->where('client.'.$source, '>', 0);
        }
        $result = $filtered->orderBy('u.name')->orderBy('u.id')->paginate(20, page: $page);
        $selected = $client === null ? $result->getCollection()->first() : (clone $base)->where('u.id', $client)->first();
        abort_if($client !== null && $selected === null, 404);

        return [
            'stats' => ['clients' => (int) ($stats->clients ?? 0), 'projects' => (int) ($stats->projects ?? 0), 'purchases' => (int) ($stats->purchases ?? 0), 'learning' => (int) ($stats->learning ?? 0)],
            'rows' => $result->getCollection()->map(fn (stdClass $row): array => $this->row($row))->all(),
            'selected' => $selected === null ? null : $this->row($selected),
            'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage(), 'search' => $search, 'source' => $source,
        ];
    }

    /** @return array<string,mixed> */
    private function row(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'name' => $row->name, 'email' => $row->email, 'emailVerified' => $row->email_verified_at !== null,
            'projects' => (int) $row->projects, 'purchases' => (int) $row->purchases, 'learning' => (int) $row->learning];
    }
}
