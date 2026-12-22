<?php

namespace Modules\Sales\Database\Seeders;

use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Sales\Actions\EnsureDefaultPipeline;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\Activity;
use Modules\Sales\Models\Contact;
use Modules\Sales\Models\Contract;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Models\FollowUp;
use Modules\Sales\Models\Opportunity;
use Modules\Sales\Models\PipelineStage;
use Modules\Sales\Models\Proposal;
use Modules\Sales\Models\ProposalLine;
use Modules\Sales\Models\StageHistory;

/**
 * Demo pipeline for the office board: one lead per lane at least, with
 * follow-ups, briefs, proposal revisions and a signed contract.
 * Idempotent: records are keyed on account names and references.
 */
class SalesDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $org instanceof Organization) {
            return;
        }
        $members = Membership::query()->where('organization_id', $org->id)->where('status', 'active')->orderBy('id')->pluck('id')->all();
        if ($members === []) {
            return;
        }
        $owner = static fn (int $i): int => (int) $members[$i % count($members)];

        $pipeline = app(EnsureDefaultPipeline::class)->handle($org);
        $stage = function (string $name) use ($org, $pipeline): PipelineStage {
            $found = PipelineStage::query()->where('organization_id', $org->id)->where('pipeline_id', $pipeline->id)->whereRaw('LOWER(name) = ?', [strtolower($name)])->first();
            if ($found instanceof PipelineStage) {
                return $found;
            }
            $positions = PipelineStage::query()->where('organization_id', $org->id)->where('pipeline_id', $pipeline->id);
            $position = $name === 'New' ? ((int) (clone $positions)->min('position')) - 1 : ((int) (clone $positions)->max('position')) + 1;

            return PipelineStage::create([
                'organization_id' => $org->id,
                'pipeline_id' => $pipeline->id,
                'name' => $name,
                'position' => $position,
                'probability' => ['New' => '10.0000', 'Lost' => '0.0000'][$name] ?? '50.0000',
            ]);
        };
        $stage('New');
        $stage('Lost');

        // A website enquiry waiting in the New lane.
        Enquiry::query()->updateOrCreate(
            ['organization_id' => $org->id, 'email' => 'elodie@school-of-the-coast.example'],
            [
                'sender' => 'Élodie Mensah',
                'organisation' => 'School of the Coast',
                'channel' => 'email',
                'needs' => 'A clear identity for the school and a simple admissions page for parents.',
                'received_at' => now()->subDays(2),
                'status' => 'new',
                'owner_id' => $owner(1),
                'next_action' => 'Call to confirm the admissions timeline',
                'follow_up_on' => now()->toDateString(),
                'brief' => ['service' => 'identity', 'goal' => 'launch', 'budget' => '1.5–2 M FCFA', 'timeframe' => 'quarter', 'source' => 'Website', 'deliverables' => ['Logo and colour system', 'Admissions landing page'], 'offers' => []],
            ],
        );

        $deals = [
            ['Open Canopy Fund', 'Abel Koffi', 'abel@opencanopy.example', 'Discovery', 'technology', 'A grants portal that lets partners report progress online.', 'Prepare discovery workshop agenda', 1, 'Referral', null],
            ['Lakeview Clinic', 'Esther Fofana', 'esther@lakeview-clinic.example', 'Discovery', 'environment', 'Install a patient queue display and train the front desk team.', 'Visit the clinic to check screens and network', 5, 'Event', null],
            ['Elmfield Library', 'Anita Sossou', 'anita@elmfield-library.example', 'Proposal', 'technology', 'A welcome counter assessment and a self-service catalogue kiosk.', 'Follow up on proposal PR-2026-101', 2, 'LinkedIn', ['PR-2026-101', 'sent', [['Welcome counter assessment', 1, 150000]]]],
            ['Cedar Bridge Academy', 'Nadia Kouassi', 'nadia@cedarbridge.example', 'Won', 'technology', 'An admissions portal with online payments for new families.', null, 0, 'Website', ['PR-2026-102', 'accepted', [['Admissions portal implementation', 1, 650000], ['Staff training session', 2, 100000]]]],
            ['Mango Arts Centre', 'Idris Pelé', 'idris@mangoarts.example', 'Won', 'identity', 'A refreshed brand for the season programme and venue signage.', null, 0, 'Partner', ['PR-2026-103', 'accepted', [['Season brand refresh', 1, 420000]]]],
        ];

        foreach ($deals as $i => [$accountName, $contactName, $email, $lane, $service, $needs, $next, $days, $source, $proposal]) {
            $account = Account::query()->firstOrCreate(
                ['organization_id' => $org->id, 'name' => $accountName],
                ['kind' => 'client', 'status' => $lane === 'Won' ? 'active' : 'prospect', 'owner_id' => $owner($i)],
            );
            $contact = Contact::query()->firstOrCreate(
                ['organization_id' => $org->id, 'account_id' => $account->id, 'name' => $contactName],
                ['email' => $email, 'consent_at' => now()],
            );
            $target = $stage($lane);
            $opportunity = Opportunity::query()->where('organization_id', $org->id)->where('account_id', $account->id)->first();
            if (! $opportunity instanceof Opportunity) {
                $opportunity = Opportunity::create([
                    'organization_id' => $org->id,
                    'account_id' => $account->id,
                    'contact_id' => $contact->id,
                    'enquiry_id' => null,
                    'stage_id' => $target->id,
                    'owner_id' => $owner($i),
                    'title' => $accountName.' — '.ucfirst($service),
                    'needs' => $needs,
                    'outputs' => 'To be confirmed in discovery.',
                    'forecast' => '0',
                    'currency' => $org->currency,
                    'expected_close' => now()->addDays(30)->toDateString(),
                    'brief' => ['service' => $service, 'goal' => 'launch', 'budget' => '', 'timeframe' => 'quarter', 'source' => $source, 'deliverables' => [], 'offers' => []],
                ]);
                StageHistory::create([
                    'organization_id' => $org->id,
                    'opportunity_id' => $opportunity->id,
                    'stage_id' => $target->id,
                    'changed_by' => $owner($i),
                    'entered_at' => now()->subDays(6 - $i),
                    'exited_at' => null,
                ]);
                Activity::create([
                    'organization_id' => $org->id,
                    'opportunity_id' => $opportunity->id,
                    'author_id' => $owner($i),
                    'author_name' => $contactName,
                    'kind' => 'Note',
                    'body' => 'Registered an enquiry from '.$source.'.',
                ]);
            }
            if ($next !== null) {
                FollowUp::query()->firstOrCreate(
                    ['organization_id' => $org->id, 'opportunity_id' => $opportunity->id, 'subject' => $next],
                    ['assigned_to' => $opportunity->owner_id, 'due_at' => now()->addDays($days)->setTime(9, 0)],
                );
            }
            if ($proposal !== null) {
                [$reference, $status, $lines] = $proposal;
                $p = Proposal::query()->firstOrCreate(
                    ['organization_id' => $org->id, 'reference' => $reference, 'revision' => 1],
                    [
                        'opportunity_id' => $opportunity->id,
                        'title' => $lines[0][0],
                        'currency' => $org->currency,
                        'status' => $status,
                        'expires_on' => now()->addDays(14)->toDateString(),
                        'terms' => '50% on signature, 50% on handover. Prices exclude VAT.',
                    ],
                );
                foreach ($lines as $position => [$label, $qty, $price]) {
                    ProposalLine::query()->firstOrCreate(
                        ['organization_id' => $org->id, 'proposal_id' => $p->id, 'position' => $position + 1],
                        ['offer_id' => null, 'description' => $label, 'quantity' => $qty, 'unit_price' => $price, 'tax_rate' => 0],
                    );
                }
                if ($status === 'accepted') {
                    Contract::query()->firstOrCreate(
                        ['organization_id' => $org->id, 'proposal_id' => $p->id],
                        ['account_id' => $account->id, 'reference' => 'CTR-'.$reference.'-R1', 'starts' => now()->toDateString(), 'signed_at' => now()],
                    );
                }
            }
        }
    }
}
