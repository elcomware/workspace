<?php

namespace Modules\Sales\Services;

use App\Support\TableQuery;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Rank all leads by address before filtering, so the directory shows the latest stage and the lifetime enquiry count. */
final class ContactDirectory
{
    /**
     * @param  array<int,string>  $members
     * @param  array<int,string>  $campaigns
     * @return array{ids:list<string>,state:array<string,mixed>,counts:array<string,int>}
     */
    public static function page(int $orgId, array $members, array $campaigns, bool $includeLeads = true): array
    {
        $contacts = DB::table('contacts as c')->join('accounts as a', 'a.id', '=', 'c.account_id')
            ->where('c.organization_id', $orgId)
            ->selectRaw("'c' || c.id as id, c.id as record_id, c.name, a.name as organisation,
                coalesce(nullif(c.email, ''), c.phone, '') as about, 'Account contact' as source,
                'Unassigned' as owner, 'Contact' as stage, c.created_at as created, 0 as is_lead, '' as objective");

        $all = $includeLeads ? self::leads($orgId, $members, $campaigns)->unionAll($contacts) : $contacts;
        // Phone numbers may be entered in local formatting or with an international prefix.
        $phone = "replace(replace(replace(replace(replace(replace(about, '+', ''), ' ', ''), '(', ''), ')', ''), '.', ''), '-', '')";
        $normalized = DB::query()->fromSub($all, 'entries')
            ->selectRaw("*, case when about like '%@%' then lower(trim(about)) else $phone end as address");
        $keyed = DB::query()->fromSub($normalized, 'normalized')
            ->selectRaw("*, coalesce(nullif(case when address like '00%' and address not like '%@%' then substr(address, 3) else address end, ''), id) as address_key");
        $ranked = DB::query()->fromSub($keyed, 'keyed')
            ->selectRaw('*, sum(is_lead) over (partition by address_key) as follow,
                row_number() over (partition by address_key order by is_lead desc, created desc, id desc) as recency');
        // Keep every standalone account contact, even if two accounts use the same address.
        $index = DB::query()->fromSub($ranked, 'ranked')->whereRaw('(recency = 1 or follow = 0)');

        return TableQuery::page($index, ['name', 'about', 'source', 'owner', 'follow', 'stage'], ['source', 'owner', 'stage'],
            'is_lead desc, case when is_lead = 1 then created end desc, name, record_id desc', ['organisation'], batchFacets: true, reuseFilteredPage: true);
    }

    /**
     * Shortlist by entered address only. PHP confirms browser normalization,
     * including Unicode cases the database collation may not fold consistently.
     *
     * @param  list<string>  $keys
     * @return list<\stdClass>
     */
    public static function duplicateCandidates(int $orgId, array $keys, bool $includeBrief, int $limit, bool $includeLeads = true, bool $includeContacts = true): array
    {
        $postgres = DB::getDriverName() === 'pgsql';
        $char = $postgres ? 'chr' : 'char';
        $trim = ($postgres ? 'btrim' : 'trim')."(about, $char(9) || $char(10) || $char(11) || $char(12) || $char(13) || ' ')";
        $phone = "replace(replace(replace(replace(replace(replace(about, '+', ''), ' ', ''), '(', ''), ')', ''), '.', ''), '-', '')";
        $phoneKey = "case when $phone like '00%' then substr($phone, 3) else $phone end";
        $unicode = $postgres ? 'octet_length(about) > char_length(about)' : 'length(cast(about as blob)) > length(about)';
        $lower = $postgres ? 'lower(('.$trim.') COLLATE "C")' : "lower($trim)";
        $slots = implode(', ', array_fill(0, count($keys), '?'));

        $contactEmail = DB::table('contacts')->where('organization_id', $orgId)->whereNotNull('email')
            ->selectRaw("email as about, '' as objective");
        $contactPhone = DB::table('contacts')->where('organization_id', $orgId)->whereNotNull('phone')
            ->selectRaw("phone as about, '' as objective");
        if ($includeLeads) {
            $candidates = DB::query()->fromSub(self::leads($orgId, [], []), 'directory_leads')->select(['about', 'objective']);
            if (! $includeBrief && $includeContacts) {
                $candidates->unionAll($contactEmail)->unionAll($contactPhone);
            }
        } else {
            $candidates = $contactEmail->unionAll($contactPhone);
        }

        return array_values(DB::query()->fromSub($candidates, 'leads')
            ->whereRaw("($lower in ($slots) or ($phoneKey) in ($slots) or $unicode)", [...$keys, ...$keys])
            ->limit($limit)->get($includeBrief ? ['about', 'objective'] : ['about'])->all());
    }

    /**
     * @param  array<int,string>  $members
     * @param  array<int,string>  $campaigns
     */
    private static function leads(int $orgId, array $members, array $campaigns): Builder
    {
        $campaign = DB::getDriverName() === 'pgsql'
            ? 'cast(? as jsonb) ->> cast(e.campaign_id as text)'
            : "json_extract(?, '$.\"' || e.campaign_id || '\"')";
        $source = "nullif(e.brief ->> 'source', ''), $campaign, case when e.site_id is null then 'Direct' else 'Website' end";
        $bindings = [json_encode((object) $campaigns, JSON_THROW_ON_ERROR)];
        $opportunities = DB::table('opportunities as o')
            ->join('accounts as a', 'a.id', '=', 'o.account_id')
            ->join('pipeline_stages as s', 's.id', '=', 'o.stage_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'o.contact_id')
            ->leftJoin('enquiries as e', 'e.id', '=', 'o.enquiry_id')
            ->where('o.organization_id', $orgId)
            ->selectRaw("'o' || o.id as id, o.id as record_id, coalesce(c.name, e.sender, a.name) as name, a.name as organisation,
                case when e.channel = 'email' or (e.id is null and c.email is not null)
                then coalesce(c.email, e.email, '') else coalesce(c.phone, e.phone, '') end as about,
                coalesce(nullif(o.brief ->> 'source', ''), $source) as source", $bindings);
        TableQuery::label($opportunities, 'o.owner_id', 'owner', $members, 'Unassigned');
        $opportunities->selectRaw("case lower(trim(s.name)) when 'new' then 'New' when 'proposal' then 'Proposal'
                when 'won' then 'Won' when 'lost' then 'Lost' else 'Discovery' end as stage,
                coalesce(e.received_at, o.created_at) as created, 1 as is_lead, o.needs as objective");

        $enquiries = DB::table('enquiries as e')
            ->leftJoin('contacts as c', 'c.id', '=', 'e.contact_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'c.account_id')
            ->leftJoin('opportunities as o', 'o.enquiry_id', '=', 'e.id')
            ->where('e.organization_id', $orgId)->whereNull('o.id')->whereIn('e.status', ['new', 'lost'])
            ->selectRaw("'e' || e.id as id, e.id as record_id, e.sender as name, coalesce(e.organisation, a.name, '') as organisation,
                case when e.channel = 'email' then coalesce(e.email, '') else coalesce(e.phone, '') end as about,
                coalesce($source) as source", $bindings);
        TableQuery::label($enquiries, 'e.owner_id', 'owner', $members, 'Unassigned');
        $enquiries->selectRaw("case when e.status = 'lost' then 'Lost' else 'New' end as stage,
                e.received_at as created, 1 as is_lead, e.needs as objective");

        return $opportunities->unionAll($enquiries);
    }
}
