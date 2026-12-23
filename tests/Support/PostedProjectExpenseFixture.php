<?php

namespace Tests\Support;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

final class PostedProjectExpenseFixture
{
    public function __construct(
        public readonly Organization $organization,
        public readonly int $owner,
        public readonly int $entity,
        public readonly int $period,
        public readonly int $expense,
        public readonly int $cash,
    ) {}

    public static function forSeededOrganization(Organization $org): self
    {
        $owner = (int) DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->value('manager_id');
        $entity = (int) DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
        $period = (int) DB::table('fiscal_periods')->where('organization_id', $org->id)->where('legal_entity_id', $entity)
            ->where('starts', '<=', today()->toDateString())->where('ends', '>=', today()->toDateString())->value('id');
        $cash = (int) DB::table('ledger_accounts')->where('organization_id', $org->id)->where('legal_entity_id', $entity)->where('role', 'cash')->value('id');
        $expense = DB::table('ledger_accounts')->insertGetId([
            'organization_id' => $org->id, 'legal_entity_id' => $entity, 'code' => '69199',
            'name' => 'Synthetic scoped expense', 'class' => 6, 'category' => 'expense',
            'normal_side' => 'debit', 'postable' => true, 'active' => true,
        ]);

        return new self($org, $owner, $entity, $period, (int) $expense, $cash);
    }

    public function add(int $project, string $ref, string $value, bool $creditExpense = false, string $status = 'posted'): void
    {
        $day = today()->toDateString();
        $entry = DB::table('journal_entries')->insertGetId([
            'organization_id' => $this->organization->id, 'legal_entity_id' => $this->entity,
            'period_id' => $this->period, 'reference' => $ref, 'transaction_date' => $day,
            'journal_code' => 'BQ', 'description' => 'Synthetic expense detail', 'currency' => 'XOF',
            'status' => $status, 'posted_by' => $status === 'posted' ? $this->owner : null,
            'posted_at' => $status === 'posted' ? now() : null,
        ]);
        DB::table('journal_lines')->insert([
            ['organization_id' => $this->organization->id, 'entry_id' => $entry, 'ledger_account_id' => $this->expense,
                'project_id' => $project, 'debit' => $creditExpense ? '0' : $value, 'credit' => $creditExpense ? $value : '0'],
            ['organization_id' => $this->organization->id, 'entry_id' => $entry, 'ledger_account_id' => $this->cash,
                'project_id' => $project, 'debit' => $creditExpense ? $value : '0', 'credit' => $creditExpense ? '0' : $value],
        ]);
    }
}
