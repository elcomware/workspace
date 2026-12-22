<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Sales\Pipeline;
use App\Contracts\Sales\PipelineSummary;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** Sales' implementation of the core pipeline read model. */
final class SalesPipelineSummary implements PipelineSummary
{
    private const CLOSED_ENQUIRY = ['converted', 'closed', 'archived', 'spam', 'lost'];

    public function summary(int $organizationId): Pipeline
    {
        $enquiries = DB::table('enquiries')->where('organization_id', $organizationId)
            ->selectRaw('count(*) as total, count(case when status not in (?, ?, ?, ?, ?) then 1 end) as open_count', self::CLOSED_ENQUIRY)
            ->first();
        $total = (int) ($enquiries->total ?? 0);
        $open = (int) ($enquiries->open_count ?? 0);
        $won = DB::table('enquiries')
            ->join('opportunities', 'opportunities.enquiry_id', '=', 'enquiries.id')
            ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.stage_id')
            ->where('enquiries.organization_id', $organizationId)
            ->whereRaw('lower(pipeline_stages.name) = ?', ['won'])
            ->distinct()->count('enquiries.id');
        $proposals = DB::table('proposals')->where('organization_id', $organizationId)
            ->selectRaw('count(*) as total, count(case when status in (?, ?) then 1 end) as awaiting_count', ['shared', 'sent'])
            ->first();

        return new Pipeline(
            openLeads: new Tally($open, $total),
            wonLeads: new Tally($won, $total),
            proposalsAwaitingDecision: new Tally((int) ($proposals->awaiting_count ?? 0), (int) ($proposals->total ?? 0)),
        );
    }

    public function priorities(PriorityContext $context): array
    {
        if (! $context->can('sales.manage')) {
            return [];
        }
        $rows = [];

        $enquiries = DB::table('enquiries')
            ->where('organization_id', $context->organizationId)
            ->whereNotIn('status', self::CLOSED_ENQUIRY)
            ->get(['id', 'sender', 'status', 'received_at']);
        foreach ($enquiries as $e) {
            $rows[] = new PriorityItem(
                key: 'lead-'.$e->id,
                group: 'Follow-ups',
                icon: 'Handshake',
                title: 'Follow up with '.$e->sender,
                detail: implode(' · ', [$e->sender, ucfirst((string) $e->status)]),
                href: $context->url('sales', null, ['open' => 'enquiry-'.$e->id]),
            );
        }

        $followUps = DB::table('follow_ups')
            ->join('opportunities', 'opportunities.id', '=', 'follow_ups.opportunity_id')
            ->leftJoin('memberships', 'memberships.id', '=', 'follow_ups.assigned_to')
            ->leftJoin('users', 'users.id', '=', 'memberships.user_id')
            ->where('follow_ups.organization_id', $context->organizationId)
            ->whereNull('follow_ups.completed_at')
            ->get(['follow_ups.id', 'follow_ups.subject', 'follow_ups.due_at', 'follow_ups.assigned_to', 'opportunities.id as opportunity', 'opportunities.title', 'users.name as owner']);
        foreach ($followUps as $f) {
            $rows[] = new PriorityItem(
                key: 'follow-up-'.$f->id,
                group: 'Follow-ups',
                icon: 'Handshake',
                title: (string) $f->subject,
                detail: implode(' · ', array_filter([$f->title, $f->assigned_to !== null && (int) $f->assigned_to === $context->memberId ? 'You' : ($f->owner ?? 'Unassigned')])),
                href: $context->url('sales', null, ['open' => $f->opportunity]),
                date: $f->due_at !== null ? substr((string) $f->due_at, 0, 10) : null,
                ownerMemberId: $f->assigned_to !== null ? (int) $f->assigned_to : null,
            );
        }

        $proposals = DB::table('proposals')
            ->leftJoin('opportunities', 'opportunities.id', '=', 'proposals.opportunity_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'opportunities.account_id')
            ->where('proposals.organization_id', $context->organizationId)
            ->whereIn('proposals.status', ['draft', 'shared', 'sent'])
            ->get(['proposals.id', 'proposals.reference', 'proposals.status', 'proposals.expires_on', 'opportunities.title', 'opportunities.owner_id', 'accounts.name as client']);
        foreach ($proposals as $q) {
            $rows[] = new PriorityItem(
                key: 'quote-'.$q->id,
                group: 'Proposals',
                icon: 'Send',
                title: (string) ($q->title ?? $q->reference),
                detail: implode(' · ', array_filter([$q->status === 'draft' ? 'Draft proposal' : 'Awaiting client decision', $q->client])),
                href: $context->url('sales', 'proposals', ['open' => $q->id]),
                date: $q->expires_on !== null ? substr((string) $q->expires_on, 0, 10) : null,
                ownerMemberId: $q->owner_id !== null ? (int) $q->owner_id : null,
                review: true,
            );
        }

        return $rows;
    }
}
