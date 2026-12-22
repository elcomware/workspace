<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Finance\Actions\AddSubAccount;
use Modules\Finance\Actions\ClosePeriod;
use Modules\Finance\Actions\CreateNextFiscalYear;
use Modules\Finance\Actions\DiscardDraftEntry;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Actions\RenameAccount;
use Modules\Finance\Actions\ReopenPeriod;
use Modules\Finance\Actions\ReverseJournalEntry;
use Modules\Finance\Actions\SetAccountActive;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\JournalEntry;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\InvalidLedgerRange;
use Modules\Finance\Services\LedgerReports;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Writes and exports of the books: journal entries, the chart of accounts, periods, CSV files. */
final class BooksController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly FinanceEntities $entities,
        private readonly LedgerReports $reports,
    ) {}

    public function storeEntry(Request $request, Organization $organization, PostJournalEntry $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $entity = $this->entities->current($request, $organization);
        $entry = $action->handle($organization, $actor, $this->entryInput($request, $entity->id, $entity->currency));
        Inertia::flash('toast', ['type' => 'success', 'message' => $entry->status === 'draft' ? 'Draft saved' : 'Posted '.$entry->reference]);

        return back();
    }

    public function updateEntry(Request $request, Organization $organization, JournalEntry $entry, PostJournalEntry $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        abort_unless($entry->organization_id === $organization->id, 404);
        $entity = $this->entities->current($request, $organization);
        abort_unless($entry->legal_entity_id === $entity->id, 404);
        $saved = $action->handle($organization, $actor, $this->entryInput($request, $entity->id, $entity->currency), $entry);
        Inertia::flash('toast', ['type' => 'success', 'message' => $saved->status === 'draft' ? 'Draft saved' : 'Posted '.$saved->reference]);

        return back();
    }

    public function reverseEntry(Request $request, Organization $organization, JournalEntry $entry, ReverseJournalEntry $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        abort_unless($entry->organization_id === $organization->id, 404);
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $reversal = $action->handle($organization, $actor, $entry, null, $request->string('date')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Reversed with '.$reversal->reference]);

        return back();
    }

    public function discardEntry(Request $request, Organization $organization, JournalEntry $entry, DiscardDraftEntry $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        abort_unless($entry->organization_id === $organization->id, 404);
        $action->handle($organization, $actor, $entry);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft discarded']);

        return back();
    }

    public function storeAccount(Request $request, Organization $organization, AddSubAccount $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['parent_id' => ['required', 'integer'], 'code' => ['required', 'string', 'max:32'], 'name' => ['required', 'string', 'max:160']]);
        $account = $action->handle($organization, $actor, $this->entities->current($request, $organization)->id, $request->integer('parent_id'), $request->string('code')->toString(), $request->string('name')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added '.$account->code.' · '.$account->name]);

        return back();
    }

    public function renameAccount(Request $request, Organization $organization, int $account, RenameAccount $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['display_name' => ['nullable', 'string', 'max:200']]);
        $action->handle($organization, $actor, $this->entities->current($request, $organization)->id, $account, $request->input('display_name'));

        return back();
    }

    public function setAccountActive(Request $request, Organization $organization, int $account, SetAccountActive $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['active' => ['required', 'boolean']]);
        $action->handle($organization, $actor, $this->entities->current($request, $organization)->id, $account, $request->boolean('active'));
        Inertia::flash('toast', ['type' => 'success', 'message' => $request->boolean('active') ? 'Account activated' : 'Account deactivated']);

        return back();
    }

    public function closePeriod(Request $request, Organization $organization, int $period, ClosePeriod $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $action->handle($organization, $actor, $this->period($request, $organization, $period));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Period closed']);

        return back();
    }

    public function reopenPeriod(Request $request, Organization $organization, int $period, ReopenPeriod $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $action->handle($organization, $actor, $this->period($request, $organization, $period), $request->string('reason')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Period reopened']);

        return back();
    }

    public function nextYear(Request $request, Organization $organization, CreateNextFiscalYear $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $action->handle($organization, $actor, $this->entities->current($request, $organization)->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Next fiscal year created']);

        return back();
    }

    public function exportLedger(Request $request, Organization $organization): StreamedResponse
    {
        $this->viewer($request, $organization);
        $entity = $this->entities->current($request, $organization);
        $request->validate(['account' => ['required', 'integer']]);
        $code = DB::table('ledger_accounts')->where('organization_id', $organization->id)->where('legal_entity_id', $entity->id)->where('id', $request->integer('account'))->value('code');
        abort_if($code === null, 404);
        $rows = $this->reports->ledgerExportRows(
            $organization->id,
            $entity->id,
            $request->integer('account'),
            InvalidLedgerRange::input($request->input('from')),
            InvalidLedgerRange::input($request->input('to')),
        )->map(static fn (array $r): array => [$r['date'], $r['journal'], $r['reference'], $r['description'], $r['debit'], $r['credit'], $r['balance']]);

        return $this->csv('general-ledger-'.$code.'.csv', ['Date', 'Journal', 'Reference', 'Description', 'Debit', 'Credit', 'Balance'], $rows);
    }

    public function exportTrialBalance(Request $request, Organization $organization): StreamedResponse
    {
        $this->viewer($request, $organization);
        $entity = $this->entities->current($request, $organization);
        $request->validate(['as_at' => ['required', 'date_format:Y-m-d'], 'from' => ['required', 'date_format:Y-m-d']]);
        $through = $request->string('as_at')->toString();
        $from = $request->string('from')->toString();
        InvalidLedgerRange::check($entity->id, null, $from, $through);
        $trial = $this->reports->trialBalance($organization->id, $entity->id, $through, $from, $request->boolean('hide_empty', true));

        return $this->csv('trial-balance.csv', ['Account', 'Name', 'Opening debit', 'Opening credit', 'Movements debit', 'Movements credit', 'Closing debit', 'Closing credit'], array_map(
            static fn (array $r): array => [$r['code'], $r['name'], $r['open_debit'], $r['open_credit'], $r['move_debit'], $r['move_credit'], $r['close_debit'], $r['close_credit']],
            $trial['rows'],
        ));
    }

    /**
     * @param  list<string>  $header
     * @param  iterable<list<string>>  $rows
     */
    private function csv(string $name, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fputcsv($out, $header, ',', '"', '');
            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function period(Request $request, Organization $organization, int $id): FiscalPeriod
    {
        return FiscalPeriod::query()->ofEntity($organization->id, $this->entities->current($request, $organization)->id)->whereKey($id)->firstOrFail();
    }

    /**
     * @return array{
     *     legal_entity_id: int,
     *     transaction_date: string,
     *     journal: string,
     *     description: string,
     *     currency: string,
     *     status: string,
     *     lines: list<array{ledger_account_id: int, debit: string, credit: string, memo: string|null, project_id: int|null}>,
     * }
     */
    private function entryInput(Request $request, int $entityId, string $currency): array
    {
        $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'journal' => ['required', 'string', 'in:'.implode(',', PostJournalEntry::JOURNALS)],
            'description' => ['required', 'string', 'max:500'],
            'mode' => ['required', 'in:post,draft'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
            'lines.*.debit' => ['nullable', 'regex:/^\d{1,16}(\.\d{1,4})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d{1,16}(\.\d{1,4})?$/'],
            'lines.*.project_id' => ['nullable', 'integer'],
        ]);
        $lines = [];
        foreach ((array) $request->input('lines') as $line) {
            $lines[] = [
                'ledger_account_id' => (int) $line['account_id'],
                'debit' => (string) ($line['debit'] ?? '0') !== '' ? (string) ($line['debit'] ?? '0') : '0',
                'credit' => (string) ($line['credit'] ?? '0') !== '' ? (string) ($line['credit'] ?? '0') : '0',
                'memo' => is_string($line['memo'] ?? null) ? $line['memo'] : null,
                'project_id' => ! empty($line['project_id']) ? (int) $line['project_id'] : null,
            ];
        }

        return [
            'legal_entity_id' => $entityId,
            'transaction_date' => $request->string('date')->toString(),
            'journal' => $request->string('journal')->toString(),
            'description' => $request->string('description')->toString(),
            'currency' => $currency,
            'status' => $request->string('mode')->toString() === 'draft' ? 'draft' : 'posted',
            'lines' => $lines,
        ];
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }

    private function viewer(Request $request, Organization $organization): void
    {
        abort_unless($request->attributes->get('active_membership') instanceof Membership, 404);
    }
}
