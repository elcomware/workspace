<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentScan;
use App\Contracts\Portal\ClientDocumentSource;
use App\Contracts\Portal\ScannedClientDocumentSource;
use App\Models\User;
use App\Support\ClientDocumentQuery;
use App\Support\PublicCommerce;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Portal\Services\Commerce\BuyerGenerationCapability;

/** Retained generated-document metadata, never output bytes or a current-download assertion. */
final readonly class CommerceGeneratedDocumentIndex implements ScannedClientDocumentSource
{
    public function __construct(private CommerceBuyerGrantDirectory $directory) {}

    /** @param list<ClientDocumentProjectScope> $projects */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
    {
        return $this->scan($viewer, $kind, $search, $after, $limit, $projects)->entries;
    }

    /** @param list<ClientDocumentProjectScope> $projects */
    public function scan(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): ClientDocumentScan
    {
        if (($kind !== null && $kind !== ClientDocumentKind::Generated) || $limit < 1 || $limit > ClientDocumentSource::MAX_BATCH || ! Schema::hasTable('commerce_generation_outputs')) {
            return new ClientDocumentScan([]);
        }
        $seller = PublicCommerce::buyerSeller($viewer);
        if ($seller === null) {
            return new ClientDocumentScan([]);
        }
        $query = DB::table('commerce_entitlement_grants as grants')
            ->join('commerce_generation_outputs as outputs', fn ($j) => $j->on('grants.organization_id', 'outputs.organization_id')->on('grants.id', 'outputs.grant_id'))
            ->join('commerce_generation_attempts as attempts', fn ($j) => $j->on('outputs.organization_id', 'attempts.organization_id')->on('outputs.grant_id', 'attempts.grant_id')->on('outputs.reservation_id', 'attempts.reservation_id')->on('outputs.attempt_id', 'attempts.id'))
            ->where('grants.organization_id', $seller->id)->where('grants.buyer_user_id', $viewer->id)
            ->where('grants.generation', 1)->where('grants.fulfilment', FulfilmentKind::Generation->value)
            ->where('attempts.phase', 'completed')->where('outputs.format', 'html')->whereNull('outputs.purged_at')
            ->where('outputs.expires_at', '>', now())->select('grants.id', 'grants.order_id')->selectRaw('DATE(outputs.created_at) AS date');
        $candidates = ClientDocumentQuery::order($query, ClientDocumentKind::Generated, 'DATE(outputs.created_at)', 'grants.id', $after)->limit($limit)->get();
        if ($candidates->isEmpty()) {
            return new ClientDocumentScan([]);
        }
        $records = collect($this->directory->forOrders($seller, $viewer, array_values($candidates->pluck('order_id')->map(fn ($id) => (int) $id)->all()), FulfilmentKind::Generation))->keyBy(fn (CommerceBuyerGrantRecord $record) => $record->grant->id);
        $entries = [];
        foreach ($candidates as $candidate) {
            $record = $records->get((int) $candidate->id);
            if ($record === null || BuyerGenerationCapability::formForGrant($record->grant) === null) {
                continue;
            }
            $order = $record->order;
            if ($search !== '' && ! collect([$order->reference, $order->titleEn, $order->titleFr])->contains(fn (string $value) => str_contains(mb_strtolower($value), mb_strtolower($search)))) {
                continue;
            }
            $title = str_starts_with(app()->getLocale(), 'fr') ? $order->titleFr : $order->titleEn;
            $entries[] = new ClientDocumentEntry(ClientDocumentKind::Generated, (int) $candidate->id, (string) $candidate->date, $title, $order->reference, 'rendered', null, route('portal.commerce.generations', [], false));
        }
        $last = $candidates->count() === $limit ? $candidates->last() : null;

        return new ClientDocumentScan($entries, $last === null ? null : new ClientDocumentCursor((string) $last->date, ClientDocumentKind::Generated, (int) $last->id));
    }
}
