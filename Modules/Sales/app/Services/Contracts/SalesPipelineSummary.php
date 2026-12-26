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
        return $this->summaryScoped($organizationId, true, true);
    }

    public function summaryScoped(int $organizationId, bool $pipeline, bool $proposals): Pipeline
    {
        $open = new Tally;
        $won = new Tally;
        $waiting = new Tally;
        if ($pipeline) {
            $enquiries = DB::table('enquiries')->where('organization_id', $organizationId)
                ->selectRaw('count(*) as total, count(case when status not in (?, ?, ?, ?, ?) then 1 end) as open_count', self::CLOSED_ENQUIRY)->first();
            $total = (int) ($enquiries->total ?? 0);
            $open = new Tally((int) ($enquiries->open_count ?? 0), $total);
            $count = DB::table('enquiries')
                ->join('opportunities', 'opportunities.enquiry_id', '=', 'enquiries.id')
                ->join('pipeline_stages', 'pipeline_stages.id', '=', 'opportunities.stage_id')
                ->where('enquiries.organization_id', $organizationId)
                ->whereRaw('lower(pipeline_stages.name) = ?', ['won'])->distinct()->count('enquiries.id');
            $won = new Tally($count, $total);
        }
        if ($proposals) {
            $quotes = DB::table('proposals')->where('organization_id', $organizationId)
                ->selectRaw('count(*) as total, count(case when status in (?, ?) then 1 end) as awaiting_count', ['shared', 'sent'])->first();
            $waiting = new Tally((int) ($quotes->awaiting_count ?? 0), (int) ($quotes->total ?? 0));
        }

        return new Pipeline(openLeads: $open, wonLeads: $won, proposalsAwaitingDecision: $waiting);
    }

    public function priorities(PriorityContext $context): array
    {
        $rows = [];
        if ($context->can('sales.pipeline.view')) {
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
                    href: $context->url('sales', null, ['open' => 'e'.$e->id]),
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
                    href: $context->url('sales', null, ['open' => 'o'.$f->opportunity]),
                    date: $f->due_at !== null ? substr((string) $f->due_at, 0, 10) : null,
                    ownerMemberId: $f->assigned_to !== null ? (int) $f->assigned_to : null,
                );
            }

        }
        if ($context->can('sales.proposals.view')) {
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
                    href: $context->url('sales', 'proposals', ['open' => 'p'.$q->id]),
                    date: $q->expires_on !== null ? substr((string) $q->expires_on, 0, 10) : null,
                    ownerMemberId: $q->owner_id !== null ? (int) $q->owner_id : null,
                    review: true,
                );
            }

        }

        return $rows;
    }
}
