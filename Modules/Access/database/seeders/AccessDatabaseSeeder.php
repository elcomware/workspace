<?php

namespace Modules\Access\Database\Seeders;

use App\Contracts\Strategy\AnnualTargets;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Access\Models\OrganizationContact;
use Modules\Access\Models\Unit;
use Modules\Access\Models\UnitAction;

/**
 * Demo data for Business units and Settings › Organisation in the
 * elcomware-studio organisation. Idempotent: keyed on natural keys.
 */
class AccessDatabaseSeeder extends Seeder
{
    /** Prototype desks: code => [name, officer title, action kind, charter]. */
    private const array DESKS = [
        'DIR' => [null, 'CEO', 'Executive decision', 'Approve priorities, review exceptions and resolve competing resource requests.'],
        'DEL' => [null, 'CTO', 'Change request', 'Document impact, testing and rollback before a release.'],
        'PPL' => [null, 'CPO', 'Staffing request', 'Review capacity, staff development and recruitment needs.'],
        'FIN' => ['Finance', 'CFO', 'Expenditure request', 'Track spend, voucher decisions and receipts.'],
        'REV' => ['Revenue', 'CRO', 'Pricing review', 'Protect contribution and renewals across offers.'],
        'SAL' => ['Sales', 'CSO', 'Opportunity review', 'Qualify demand and confirm handover to delivery.'],
        'OPS' => ['Operations', 'COO', 'Process improvement', 'Track handoffs, capacity and service quality.'],
        'COM' => ['Communications', 'CCO', 'Publication sign-off', 'Review messages, evidence and accessibility before distribution.'],
        'MKT' => ['Marketing', 'CMO', 'Campaign brief', 'Connect campaigns to audiences and measurable enquiries.'],
    ];

    public function run(): void
    {
        DemoData::assertAllowed();

        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        if ($organization === null) {
            return;
        }

        $root = Unit::query()->where('organization_id', $organization->id)->where('code', 'DIR')->first();

        foreach (self::DESKS as $code => [$name, $title, $kind, $charter]) {
            $unit = Unit::query()->where('organization_id', $organization->id)->where('code', $code)->first();
            if ($unit === null) {
                if ($name === null) {
                    continue;
                }
                $unit = Unit::create([
                    'organization_id' => $organization->id,
                    'parent_id' => null,
                    'location_id' => $root?->location_id,
                    'code' => $code,
                    'name' => $name,
                ]);
            }
            // The predefined desks are peers. Correct only the old demo parent,
            // not a custom reporting line under another unit.
            if ($root !== null && $unit->id !== $root->id && $unit->parent_id === $root->id) {
                $unit->parent_id = null;
            }
            $unit->fill(['officer_title' => $title, 'action_kind' => $kind, 'charter' => $charter])->save();
        }

        OrganizationContact::query()->firstOrCreate(['organization_id' => $organization->id], [
            'draft' => $this->prototypeContact(),
            'published' => $this->prototypeContact(),
            'published_at' => now(),
        ]);

        $this->seedActions($organization, $root);
    }

    /** @return array<string, string> */
    private function prototypeContact(): array
    {
        return [
            'organisation' => 'Elcomware',
            'address' => "[Street address]\n[PO Box] · Lomé, Togo",
            'phone' => '+228 XX XX XX XX',
            'email' => 'contact@elcomware.example',
            'linkedin' => '[LinkedIn]',
            'github' => 'https://github.com/elcomware',
            'whatsapp' => '[WhatsApp]',
            'facebook' => '',
            'instagram' => '[Instagram]',
            'youtube' => '',
            'x' => '',
        ];
    }

    private function seedActions(Organization $organization, ?Unit $root): void
    {
        if ($root === null || $root->lead_id === null) {
            return;
        }
        $reviewer = Membership::query()->where('organization_id', $organization->id)->where('status', 'active')
            ->whereKeyNot($root->lead_id)->orderBy('id')->first();
        $target = collect(app(AnnualTargets::class)->forOrganization($organization->id))
            ->first(fn ($t): bool => $t->unit === $root->name);
        if ($reviewer === null || $target === null) {
            return;
        }

        $rows = [
            ['Approve the 2026 sprint baseline policy', 'Approved', '2026-03-31', 1, 1, 0, 'Policy signed and shared with delivery leads.', 'Board minute 2026-03'],
            ['Resolve Q3 delivery resourcing conflict', 'For review', '2026-09-30', 1, 1, 1500000, 'Second engineer moved to the Academy platform for six weeks.', 'Resourcing memo v2'],
            ['Quarterly exception review with unit leads', 'In progress', '2026-12-15', 4, 3, 0, 'Three of four reviews held; Q4 review booked.', ''],
            ['Approve 2027 capacity plan', 'Planned', '2026-12-31', 1, 0, 4500000, 'Draft plan due from People & Culture.', ''],
        ];

        foreach ($rows as [$title, $status, $due, $goal, $actual, $budget, $note, $evidence]) {
            UnitAction::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'unit_id' => $root->id, 'title' => $title],
                [
                    'year' => $target->year,
                    'indicator_id' => $target->indicatorId,
                    'kind' => $root->action_kind ?: 'Unit action',
                    'owner_id' => $root->lead_id,
                    'reviewer_id' => $reviewer->id,
                    'due_on' => $due,
                    'metric' => 'Completed items',
                    'target' => $goal,
                    'actual' => $actual,
                    'budget' => $budget,
                    'note' => $note,
                    'evidence' => $evidence === '' ? null : $evidence,
                    'status' => $status,
                    'trail' => [['at' => now()->toISOString(), 'by' => $root->lead_id, 'status' => $status, 'note' => $note]],
                ],
            );
        }
    }
}
