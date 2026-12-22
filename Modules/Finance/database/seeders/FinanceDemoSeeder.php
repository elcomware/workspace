<?php

namespace Modules\Finance\Database\Seeders;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\ApplyChartOfAccounts;
use Modules\Finance\Actions\ClosePeriod;
use Modules\Finance\Actions\PostJournalEntry;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;
use Modules\Finance\Services\FiscalCalendar;

/**
 * Two months of believable books for Elcomware Studio (Togo, SARL, XOF): capital, a bank account
 * and a mobile-money wallet, invoices with 18% VAT and their payments, supplier bills and payments,
 * salaries, bank fees and one piece of equipment with its depreciation. Every amount has a reason.
 * Running it twice adds nothing: each entry is found again by its description.
 */
class FinanceDemoSeeder extends Seeder
{
    private Organization $org;

    private Membership $actor;

    private int $entityId;

    /** @var array<string, int> account ids by code */
    private array $ids = [];

    private PostJournalEntry $post;

    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        $entity = $org !== null ? app(LegalEntities::class)->primary($org->id) : null;
        $actor = $org !== null ? Membership::query()->where('organization_id', $org->id)->orderBy('id')->first() : null;
        if ($org === null || $entity === null || $actor === null) {
            return;
        }
        $this->org = $org;
        $this->actor = $actor;
        $this->entityId = $entity->id;
        $this->post = app(PostJournalEntry::class);

        DB::transaction(function () use ($entity): void {
            DB::table('legal_entities')->where('id', $entity->id)->where('legal_form', 'OTHER')->update(['legal_form' => 'SARL']);
            app(ApplyChartOfAccounts::class)->handle($this->org, $this->entityId);
            app(FiscalCalendar::class)->ensureYear($this->org->id, $this->entityId, '2026-06-01', $entity->fiscalYearStartMonth);
            $this->accounts();
            $this->capital();
            $this->equipment();
            $this->invoices();
            $this->supplierBills();
            $this->payroll();
            $this->bankLife();
            $this->draft();
            $this->closeNovember();
        });
    }

    private function accounts(): void
    {
        $find = fn (string $code): LedgerAccount => LedgerAccount::query()->ofEntity($this->org->id, $this->entityId)->where('code', $code)->firstOrFail();
        foreach ([['521', '5211', 'Ecobank Togo, compte courant'], ['55', '5511', 'T-Money']] as [$parent, $code, $name]) {
            $p = $find($parent);
            LedgerAccount::query()->firstOrCreate(
                ['organization_id' => $this->org->id, 'legal_entity_id' => $this->entityId, 'code' => $code],
                ['parent_id' => $p->id, 'name' => $name, 'category' => $p->category, 'normal_side' => $p->normal_side, 'class' => $p->class, 'section' => $p->section, 'pack_code' => $p->pack_code, 'postable' => true, 'active' => true],
            );
        }
        $this->ids = LedgerAccount::query()->ofEntity($this->org->id, $this->entityId)->pluck('id', 'code')->all();
        $bank = DB::table('bank_accounts')->where('organization_id', $this->org->id)->where('legal_entity_id', $this->entityId)->orderBy('id')->first();
        if ($bank === null) {
            DB::table('bank_accounts')->insert(['organization_id' => $this->org->id, 'legal_entity_id' => $this->entityId, 'ledger_account_id' => $this->id('5211'), 'name' => 'Ecobank Togo Operating', 'currency' => 'XOF', 'masked_number' => '•••• 4821', 'created_at' => now(), 'updated_at' => now()]);
        } elseif ((int) $bank->ledger_account_id !== $this->id('5211')) {
            DB::table('bank_accounts')->where('id', $bank->id)->update(['ledger_account_id' => $this->id('5211'), 'updated_at' => now()]);
        }
    }

    private function id(string $code): int
    {
        return $this->ids[$code] ?? throw new \RuntimeException('The chart has no account '.$code.'.');
    }

    /**
     * Posts one balanced entry once. Lines are [account code, debit, credit, memo].
     *
     * @param  list<array{0: string, 1: string|int, 2: string|int, 3?: string|null, 4?: int|null}>  $lines
     */
    private function entry(string $date, string $journal, string $description, array $lines, ?int $projectId = null): int
    {
        $found = DB::table('journal_entries')->where('organization_id', $this->org->id)->where('legal_entity_id', $this->entityId)->where('description', $description)->value('id');
        if ($found !== null) {
            return (int) $found;
        }

        return $this->post->handle($this->org, $this->actor, [
            'legal_entity_id' => $this->entityId, 'transaction_date' => $date, 'journal' => $journal, 'description' => $description, 'currency' => 'XOF',
            'lines' => array_map(fn (array $l): array => ['ledger_account_id' => $this->id($l[0]), 'debit' => $l[1], 'credit' => $l[2], 'memo' => $l[3] ?? null, 'project_id' => $l[4] ?? null], $lines),
        ])->id;
    }

    private function capital(): void
    {
        $this->entry('2026-11-02', 'BQ', 'Share capital paid in by the partners', [['5211', '10000000', 0, 'Capital paid into the bank'], ['101', 0, '10000000', 'Share capital']]);
    }

    private function equipment(): void
    {
        $bought = $this->entry('2026-11-05', 'AC', 'Laptops and screens for the design team', [['244', '1260000', 0, 'Equipment at cost'], ['481', 0, '1260000', 'Owed to the equipment supplier']]);
        $this->entry('2026-12-03', 'BQ', 'Payment to the equipment supplier', [['481', '1260000', 0], ['5211', 0, '1260000']]);
        $depreciation = $this->entry('2026-11-30', 'OD', 'Depreciation of equipment for November', [['681', '35000', 0, '1 260 000 over 36 months'], ['284', 0, '35000']]);
        $asset = DB::table('fixed_assets')->where('organization_id', $this->org->id)->where('legal_entity_id', $this->entityId)->where('name', 'Laptops and screens')->value('id');
        if ($asset === null) {
            $asset = DB::table('fixed_assets')->insertGetId(['organization_id' => $this->org->id, 'legal_entity_id' => $this->entityId, 'tag' => app(ReferenceNumbers::class)->next($this->org->id, 'fixed_asset', '2026-11-05', $this->entityId), 'name' => 'Laptops and screens', 'cost' => '1260000', 'currency' => 'XOF', 'acquired_on' => '2026-11-05', 'useful_months' => 36, 'created_at' => now(), 'updated_at' => now()]);
        }
        $period = FiscalPeriod::query()->ofEntity($this->org->id, $this->entityId)->whereDate('starts', '2026-11-01')->first();
        if ($period !== null && ! DB::table('depreciation_entries')->where('organization_id', $this->org->id)->where('asset_id', $asset)->where('period_id', $period->id)->exists()) {
            DB::table('depreciation_entries')->insert(['organization_id' => $this->org->id, 'asset_id' => $asset, 'period_id' => $period->id, 'entry_id' => $depreciation, 'amount' => '35000', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function invoices(): void
    {
        $names = app(ClientAccounts::class)->names($this->org->id);
        $accounts = array_keys($names);
        $projects = [];
        foreach (app(ProjectPortfolio::class)->projects($this->org->id) as $p) {
            $projects[] = $p;
        }
        if ($accounts === [] || $projects === []) {
            return;
        }
        $first = $projects[0];
        $second = $projects[1] ?? $projects[0];

        // [date, due, title, net, project, paid on]
        foreach ([
            ['2026-11-04', '2026-12-04', 'Discovery workshop', 2000000, $first, '2026-11-20'],
            ['2026-11-18', '2026-12-18', 'Website retainer, November', 1500000, $second, '2026-12-05'],
            ['2026-12-03', '2026-12-15', 'Brand guidelines', 800000, $second, null],
            ['2026-12-10', '2027-01-09', 'Platform build, milestone 2', 3000000, $first, null],
        ] as [$date, $due, $title, $net, $project, $paidOn]) {
            $this->invoice($date, $due, $title, $net, $project->id, $project->accountId, $paidOn);
        }

        // The deposit invoice created with the workspace: tie it to its entry if that is missing.
        $deposit = DB::table('invoices')->where('organization_id', $this->org->id)->where('legal_entity_id', $this->entityId)->where('reference', 'INV-2026-001')->first();
        if ($deposit !== null && $deposit->entry_id === null) {
            $id = $this->entry($deposit->issued_on, 'VT', 'Lomé Academy deposit invoice', [['411', '6800000', 0, '40% deposit receivable'], ['706', 0, '6800000', '40% deposit revenue']]);
            DB::table('invoices')->where('id', $deposit->id)->update(['entry_id' => $id]);
        }
    }

    private function invoice(string $date, string $due, string $title, int $net, int $projectId, int $accountId, ?string $paidOn): void
    {
        $exists = DB::table('invoice_lines as l')->join('invoices as i', 'i.id', '=', 'l.invoice_id')->where('i.organization_id', $this->org->id)->where('l.description', $title)->exists();
        if ($exists) {
            return;
        }
        $vat = (string) intdiv($net * 18, 100);
        $total = (string) ($net + (int) $vat);
        $reference = app(ReferenceNumbers::class)->next($this->org->id, 'invoice', $date, $this->entityId);
        $entry = $this->entry($date, 'VT', 'Invoice '.$reference.' · '.$title, [['411', $total, 0, 'Client owes the total with VAT'], ['706', 0, (string) $net, $title], ['4431', 0, $vat, 'VAT at 18%']]);
        $invoice = DB::table('invoices')->insertGetId(['organization_id' => $this->org->id, 'legal_entity_id' => $this->entityId, 'account_id' => $accountId, 'project_id' => $projectId, 'reference' => $reference, 'issued_on' => $date, 'due_on' => $due, 'currency' => 'XOF', 'status' => $paidOn !== null ? 'paid' : 'issued', 'entry_id' => $entry, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('invoice_lines')->insert(['organization_id' => $this->org->id, 'invoice_id' => $invoice, 'description' => $title, 'quantity' => 1, 'unit_price' => $net, 'tax_rate' => 18, 'created_at' => now(), 'updated_at' => now()]);
        if ($paidOn === null) {
            return;
        }
        $receipt = app(ReferenceNumbers::class)->next($this->org->id, 'receipt', $paidOn);
        $payEntry = $this->entry($paidOn, 'BQ', 'Payment received for '.$reference, [['5211', $total, 0, 'Bank transfer received'], ['411', 0, $total, $title]]);
        $payment = DB::table('payments')->insertGetId(['organization_id' => $this->org->id, 'account_id' => $accountId, 'reference' => $receipt, 'paid_on' => $paidOn, 'method' => 'bank', 'currency' => 'XOF', 'amount' => $total, 'entry_id' => $payEntry, 'recorded_by' => $this->actor->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('allocations')->insert(['organization_id' => $this->org->id, 'payment_id' => $payment, 'invoice_id' => $invoice, 'amount' => $total, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function supplierBills(): void
    {
        $this->entry('2026-11-08', 'AC', 'Office rent and internet for November', [['638', '400000', 0, 'Rent and internet'], ['4452', '72000', 0, 'VAT we can recover'], ['401', 0, '472000', 'Owed to the landlord']]);
        $this->entry('2026-11-25', 'BQ', 'Payment of the November rent', [['401', '472000', 0], ['5211', 0, '472000']]);
        $first = app(ProjectPortfolio::class)->projects($this->org->id);
        $project = null;
        foreach ($first as $p) {
            $project = $p->id;
            break;
        }
        $this->entry('2026-12-02', 'AC', 'Freelance developer for the platform build', [['605', '600000', 0, 'Direct delivery cost', $project], ['4452', '108000', 0, 'VAT we can recover'], ['401', 0, '708000', 'Owed to the freelancer']]);
    }

    private function payroll(): void
    {
        $this->entry('2026-11-28', 'OD', 'Salaries for November', [['661', '1500000', 0, 'Staff costs'], ['422', 0, '1500000', 'Net salaries owed']]);
        $this->entry('2026-11-30', 'BQ', 'Payment of November salaries', [['422', '1500000', 0], ['5211', 0, '1500000']]);
    }

    private function bankLife(): void
    {
        $this->entry('2026-11-12', 'BQ', 'Top up of the T-Money wallet', [['5511', '100000', 0, 'Moved to the wallet'], ['5211', 0, '100000']]);
        $this->entry('2026-11-30', 'BQ', 'Bank fees for November', [['631', '7500', 0, 'Account fees'], ['5211', 0, '7500']]);
        $this->entry('2026-12-11', 'BQ', 'Courier and airtime paid from the T-Money wallet', [['638', '25000', 0, 'Courier and airtime'], ['5511', 0, '25000']]);
        $this->entry('2026-12-15', 'BQ', 'Bank fees for December', [['631', '7500', 0, 'Account fees'], ['5211', 0, '7500']]);
    }

    /** One balanced draft waiting in December, so the journal shows a draft. */
    private function draft(): void
    {
        $description = 'Draft: insurance for the studio, to be posted when the invoice arrives';
        if (DB::table('journal_entries')->where('organization_id', $this->org->id)->where('legal_entity_id', $this->entityId)->where('description', $description)->exists()) {
            return;
        }
        $this->post->handle($this->org, $this->actor, [
            'legal_entity_id' => $this->entityId, 'transaction_date' => '2026-12-18', 'journal' => 'AC', 'description' => $description, 'currency' => 'XOF', 'status' => 'draft',
            'lines' => [['ledger_account_id' => $this->id('638'), 'debit' => '150000', 'credit' => 0], ['ledger_account_id' => $this->id('401'), 'debit' => 0, 'credit' => '150000']],
        ]);
    }

    private function closeNovember(): void
    {
        $period = FiscalPeriod::query()->ofEntity($this->org->id, $this->entityId)->whereDate('starts', '2026-11-01')->first();
        if ($period instanceof FiscalPeriod && $period->status === 'open') {
            app(ClosePeriod::class)->handle($this->org, $this->actor, $period);
        }
    }
}
