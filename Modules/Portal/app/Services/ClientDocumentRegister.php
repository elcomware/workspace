<?php

namespace Modules\Portal\Services;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentSource;
use App\Contracts\Portal\ScannedClientDocumentSource;
use App\Models\User;
use Illuminate\Container\Attributes\Tag;
use LogicException;

final readonly class ClientDocumentRegister
{
    public const PAGE = 20;

    /** @param iterable<ClientDocumentSource> $sources */
    public function __construct(#[Tag(ClientDocumentSource::TAG)] private iterable $sources) {}

    /** @param list<ClientDocumentProjectScope> $projects
     * @return array{rows:list<ClientDocumentEntry>,next:?ClientDocumentCursor}
     */
    public function read(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, array $projects): array
    {
        if (! $viewer->hasVerifiedEmail()) {
            return ['rows' => [], 'next' => null];
        }
        $rows = [];
        $seen = [];
        $boundary = null;
        foreach ($this->sources as $source) {
            $scan = $source instanceof ScannedClientDocumentSource ? $source->scan($viewer, $kind, $search, $after, self::PAGE + 1, $projects) : null;
            $entries = $scan === null ? $source->entries($viewer, $kind, $search, $after, self::PAGE + 1, $projects) : $scan->entries;
            if (count($entries) > self::PAGE + 1) {
                throw new LogicException('A document source exceeded its read limit.');
            }
            $previous = $after?->order();
            foreach ($entries as $entry) {
                $key = $entry->kind->value.':'.$entry->id;
                $order = $entry->order();
                if ($entry->id < 1 || ($kind !== null && $entry->kind !== $kind) || isset($seen[$key]) || ($previous !== null && $order >= $previous)) {
                    throw new LogicException('A document source returned an invalid order.');
                }
                $seen[$key] = true;
                $rows[] = $entry;
                $previous = $order;
            }
            if ($scan?->scanBoundary !== null) {
                $scanned = $scan->scanBoundary;
                if (($after !== null && $scanned->order() >= $after->order()) || ($previous !== null && $scanned->order() > $previous)) {
                    throw new LogicException('Invalid document scan boundary.');
                }
                if ($boundary === null || $scanned->order() > $boundary->order()) {
                    $boundary = $scanned;
                }
            }
        }
        usort($rows, fn (ClientDocumentEntry $a, ClientDocumentEntry $b) => $b->order() <=> $a->order());
        if ($boundary !== null) {
            // Do not advance below an incomplete source's newest scan boundary:
            // its unseen rows may still precede other sources' older documents.
            $rows = array_values(array_filter($rows, fn (ClientDocumentEntry $row) => $row->order() >= $boundary->order()));
        }
        $page = array_slice($rows, 0, self::PAGE);
        $last = count($rows) > self::PAGE ? $page[self::PAGE - 1] : null;

        return ['rows' => $page, 'next' => $last === null ? $boundary : new ClientDocumentCursor($last->date, $last->kind, $last->id)];
    }
}
