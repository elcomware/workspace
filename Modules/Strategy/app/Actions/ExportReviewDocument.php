<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\MemberDirectory;
use App\Contracts\Documents\LetterDrafts;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Strategy\Models\StrategyReview;

/**
 * Exports a quarterly strategy review to Document Studio through the core
 * LetterDrafts contract (zero cross-module import of Documents).
 */
final class ExportReviewDocument
{
    public function __construct(
        private readonly LetterDrafts $letters,
        private readonly MemberDirectory $members,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, StrategyReview $review): int
    {
        $names = $this->members->displayNames($organization->id);
        $lines = [
            $review->title,
            'Quarter: '.$review->quarter,
            'Scheduled: '.$review->scheduled_on->toDateString(),
            'Status: '.ucfirst($review->status),
            'Chair: '.($review->chair_id !== null ? ($names[$review->chair_id] ?? 'Member') : 'Executive lead'),
            '',
        ];

        if ($review->summary) {
            $lines[] = 'Executive summary';
            $lines[] = $review->summary;
            $lines[] = '';
        }

        $lines[] = 'Agenda (at-risk objectives & KPIs)';
        foreach ($review->agenda ?? [] as $item) {
            $title = (string) ($item['title'] ?? 'Item');
            $kind = strtoupper((string) ($item['kind'] ?? 'topic'));
            $status = str_replace('_', ' ', (string) ($item['status'] ?? ''));
            $notes = (string) ($item['notes'] ?? '');
            $lines[] = "- [{$kind}] {$title}".($status !== '' ? " ({$status})" : '').($notes !== '' ? " — {$notes}" : '');
        }
        $lines[] = '';

        $lines[] = 'Decisions recorded';
        foreach ($review->decisions ?? [] as $decision) {
            $text = (string) ($decision['text'] ?? '');
            if ($text !== '') {
                $lines[] = '- '.$text;
            }
        }
        $lines[] = '';

        $lines[] = 'Assigned actions';
        foreach ($review->actions ?? [] as $act) {
            $title = (string) ($act['title'] ?? '');
            $owner = (string) ($act['owner'] ?? 'Unassigned');
            $due = (string) ($act['due'] ?? '');
            $state = (string) ($act['status'] ?? 'open');
            $lines[] = "- {$title} · Owner: {$owner}".($due !== '' ? " · Due: {$due}" : '')." · [{$state}]";
        }

        $docVersionId = $this->letters->draft(
            $organization,
            $actor,
            'memo',
            $review->title.' — '.$review->quarter,
            implode("\n", $lines),
        );

        $review->update(['exported_document_id' => $docVersionId]);
        $this->audit->record($organization, $actor, 'strategy.review.exported', 'strategy_review', $review->id, [
            'document_version_id' => $docVersionId,
        ]);

        return $docVersionId;
    }
}
