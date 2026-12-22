<?php

namespace Database\Seeders;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class WorkspaceDemoSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();

        $director = $this->seedUser('Amina Mensah', 'test@example.com');
        $opsUser = $this->seedUser('Kofi Agbeko', 'kofi@elcomware.test');
        $peopleUser = $this->seedUser('Nadia Ouedraogo', 'nadia@elcomware.test');
        $clientUser = $this->seedUser('Dr. Yao Kodjo', 'client@lome-academy.example');

        $existingOrg = Organization::query()->where('slug', 'elcomware-studio')->first();
        if ($existingOrg !== null && DB::table('projects')->where('organization_id', $existingOrg->id)->exists()) {
            return;
        }

        $org = $existingOrg ?? app(OrganizationProvisioning::class)->bootstrap(
            $director,
            'Elcomware Studio',
            'elcomware-studio',
            'XOF',
        );

        DB::transaction(function () use ($org, $director, $opsUser, $peopleUser, $clientUser): void {
            $owner = Membership::query()
                ->where('organization_id', $org->id)
                ->where('user_id', $director->id)
                ->firstOrFail();

            $opsMember = $this->addMember($org, $opsUser, 'Kofi Agbeko', 'operations_officer', $owner);
            $peopleMember = $this->addMember($org, $peopleUser, 'Nadia Ouedraogo', 'people_officer', $owner);

            // Personal notes for dashboard starter chart
            if (DB::table('personal_notes')->where('user_id', $director->id)->count() === 0) {
                foreach ([
                    [0, 'Finalize Q1 workspace rollout review and client launch checklist.'],
                    [1, 'Confirm Lomé studio delivery baseline with Kofi before steering call.'],
                    [3, 'Review bilingual brand guidelines for the West Africa portal launch.'],
                ] as [$daysAgo, $text]) {
                    DB::table('personal_notes')->insert([
                        'user_id' => $director->id,
                        'content' => json_encode([
                            'type' => 'doc',
                            'content' => [[
                                'type' => 'paragraph',
                                'content' => [['type' => 'text', 'text' => $text]],
                            ]],
                        ], JSON_THROW_ON_ERROR),
                        'created_at' => now()->subDays($daysAgo),
                        'updated_at' => now()->subDays($daysAgo),
                    ]);
                }
            }

            // 1. Access: locations, units, teams
            $lomeId = DB::table('locations')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Lomé Flagship Studio',
                'country' => 'TG',
                'city' => 'Lomé',
                'address' => 'Boulevard du 13 Janvier, Quartier Administratif',
                'timezone' => 'Africa/Lome',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $directionUnit = DB::table('units')->insertGetId([
                'organization_id' => $org->id,
                'parent_id' => null,
                'location_id' => $lomeId,
                'code' => 'DIR',
                'name' => 'Direction & Strategy',
                'lead_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $deliveryUnit = DB::table('units')->insertGetId([
                'organization_id' => $org->id,
                'parent_id' => $directionUnit,
                'location_id' => $lomeId,
                'code' => 'DEL',
                'name' => 'Product & Delivery',
                'lead_id' => $opsMember->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $peopleUnit = DB::table('units')->insertGetId([
                'organization_id' => $org->id,
                'parent_id' => $directionUnit,
                'location_id' => $lomeId,
                'code' => 'PPL',
                'name' => 'People & Culture',
                'lead_id' => $peopleMember->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $studioTeam = DB::table('teams')->insertGetId([
                'organization_id' => $org->id,
                'unit_id' => $deliveryUnit,
                'name' => 'Core Engineering & Design',
                'lead_id' => $opsMember->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([$owner->id, $opsMember->id, $peopleMember->id] as $mId) {
                DB::table('team_members')->insert([
                    'organization_id' => $org->id,
                    'team_id' => $studioTeam,
                    'member_id' => $mId,
                    'starts' => now()->subMonths(6),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // 2. Publishing: EN/FR/AR locales, site, published pages, menus, questionnaire
            $enLocale = DB::table('locales')->insertGetId([
                'organization_id' => $org->id,
                'tag' => 'en-GB',
                'direction' => 'ltr',
                'currency' => 'XOF',
                'timezone' => 'Africa/Lome',
                'decimal_mark' => '.',
                'group_mark' => ',',
                'precision_digits' => 0,
                'date_pattern' => 'd M Y',
                'percent_pattern' => '{n}%',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $frLocale = DB::table('locales')->insertGetId([
                'organization_id' => $org->id,
                'tag' => 'fr-TG',
                'direction' => 'ltr',
                'currency' => 'XOF',
                'timezone' => 'Africa/Lome',
                'decimal_mark' => ',',
                'group_mark' => ' ',
                'precision_digits' => 0,
                'date_pattern' => 'd M Y',
                'percent_pattern' => '{n} %',
                'fallback_id' => $enLocale,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $arLocale = DB::table('locales')->insertGetId([
                'organization_id' => $org->id,
                'tag' => 'ar',
                'direction' => 'rtl',
                'currency' => 'XOF',
                'timezone' => 'Africa/Lome',
                'decimal_mark' => '.',
                'group_mark' => ',',
                'precision_digits' => 0,
                'date_pattern' => 'Y-m-d',
                'percent_pattern' => '%{n}',
                'fallback_id' => $enLocale,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $siteId = DB::table('sites')->insertGetId([
                'organization_id' => $org->id,
                'hostname' => 'elcomware.test',
                'default_locale_id' => $enLocale,
                'name' => 'Elcomware Public Site',
                'contacts' => json_encode(['email' => 'hello@elcomware.com', 'phone' => '+228 22 00 00 00'], JSON_THROW_ON_ERROR),
                'social_links' => json_encode(['linkedin' => 'https://linkedin.com/company/elcomware'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([$enLocale, $frLocale, $arLocale] as $locId) {
                DB::table('site_locales')->insert([
                    'organization_id' => $org->id,
                    'site_id' => $siteId,
                    'locale_id' => $locId,
                    'enabled' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $homePage = DB::table('pages')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'kind' => 'landing',
                'internal_name' => 'Public Home',
                'template' => 'front',
                'author_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $enRoute = DB::table('page_routes')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'page_id' => $homePage,
                'locale_id' => $enLocale,
                'path' => '/',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $frRoute = DB::table('page_routes')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'page_id' => $homePage,
                'locale_id' => $frLocale,
                'path' => '/',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $arRoute = DB::table('page_routes')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'page_id' => $homePage,
                'locale_id' => $arLocale,
                'path' => '/',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $enVersion = DB::table('page_versions')->insertGetId([
                'organization_id' => $org->id,
                'route_id' => $enRoute,
                'revision' => 1,
                'title' => 'Work should fit people.',
                'description' => 'We build customised identities, software and physical spaces that help teams work better.',
                'status' => 'published',
                'published_at' => now()->subDays(5),
                'author_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('page_versions')->insert([
                'organization_id' => $org->id,
                'route_id' => $frRoute,
                'revision' => 1,
                'title' => 'Le travail doit s’adapter aux personnes.',
                'description' => 'Identités, logiciels et espaces de travail conçus sur mesure.',
                'status' => 'published',
                'published_at' => now()->subDays(5),
                'author_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('page_versions')->insert([
                'organization_id' => $org->id,
                'route_id' => $arRoute,
                'revision' => 1,
                'title' => 'العمل يجب أن يناسب الناس.',
                'description' => 'نبني هويات وبرمجيات ومساحات عمل مخصصة تساعد الفرق على العمل بشكل أفضل.',
                'status' => 'published',
                'published_at' => now()->subDays(5),
                'author_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('content_blocks')->insert([
                'organization_id' => $org->id,
                'version_id' => $enVersion,
                'position' => 0,
                'kind' => 'hero',
                'settings' => json_encode(['fullWidth' => true, 'poster' => '/media/slot/site.film.home.poster'], JSON_THROW_ON_ERROR),
                'body' => json_encode(['eyebrow' => 'ELCOMWARE WORKSPACE', 'heading' => 'Work should fit people.', 'lead' => 'We build customised identities, software and physical spaces.'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $menuId = DB::table('menus')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'locale_id' => $enLocale,
                'placement' => 'header',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            foreach ([['Home', 0], ['Services', 1], ['Work', 2], ['Careers', 3]] as [$label, $pos]) {
                DB::table('menu_items')->insert([
                    'organization_id' => $org->id,
                    'menu_id' => $menuId,
                    'label' => $label,
                    'position' => $pos,
                    'route_id' => $enRoute,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $qId = DB::table('questionnaires')->insertGetId([
                'organization_id' => $org->id,
                'version_id' => $enVersion,
                'title' => 'Project discovery brief',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('questions')->insert([
                'organization_id' => $org->id,
                'questionnaire_id' => $qId,
                'prompt' => 'Which area do you need help with first?',
                'kind' => 'select',
                'choices' => json_encode(['Brand Identity', 'Custom Software', 'Work Environment'], JSON_THROW_ON_ERROR),
                'position' => 0,
                'required' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 3. Catalogue
            $brandGroup = DB::table('service_groups')->insertGetId([
                'organization_id' => $org->id,
                'code' => 'ID',
                'name' => 'Brand & Identity',
                'description' => 'Visual identity, typography, guidelines and launch stationery.',
                'strategy' => 'differentiation',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $techGroup = DB::table('service_groups')->insertGetId([
                'organization_id' => $org->id,
                'code' => 'SW',
                'name' => 'Software & Systems',
                'description' => 'Custom business platforms, portals and workflow automation.',
                'strategy' => 'differentiation',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $offer1 = DB::table('offers')->insertGetId([
                'organization_id' => $org->id,
                'group_id' => $brandGroup,
                'code' => 'ID-SYSTEM',
                'name' => 'Complete Identity System',
                'description' => 'Logo system, brand manual, stationery and bilingual templates.',
                'before_sale' => 'Brand audit & positioning workshop',
                'after_sale' => '90-day brand governance check-in',
                'delivery_kind' => 'project',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $offer2 = DB::table('offers')->insertGetId([
                'organization_id' => $org->id,
                'group_id' => $techGroup,
                'code' => 'SW-PORTAL',
                'name' => 'Custom Operations Portal',
                'description' => 'Multi-tenant Laravel + React platform with client portal.',
                'before_sale' => 'Architecture discovery & scoping',
                'after_sale' => 'Ongoing SLA support & upgrades',
                'delivery_kind' => 'project',
                'active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('offer_prices')->insert([
                [
                    'organization_id' => $org->id,
                    'offer_id' => $offer1,
                    'currency' => 'XOF',
                    'amount' => 4500000,
                    'effective_from' => now()->subMonths(2)->toDateString(),
                    'unit' => 'package',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'organization_id' => $org->id,
                    'offer_id' => $offer2,
                    'currency' => 'XOF',
                    'amount' => 12500000,
                    'effective_from' => now()->subMonths(2)->toDateString(),
                    'unit' => 'project',
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);

            // 4. Marketing & Sales
            $campaignId = DB::table('campaigns')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Q1 West Africa Studio Launch',
                'channel' => 'organic',
                'owner_id' => $owner->id,
                'budget' => 1800000,
                'currency' => 'XOF',
                'starts' => now()->subDays(20)->toDateString(),
                'ends' => now()->addDays(40)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $account1 = DB::table('accounts')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Lomé Academy Group',
                'kind' => 'institution',
                'status' => 'active',
                'website' => 'https://lome-academy.example',
                'country' => 'TG',
                'owner_id' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $account2 = DB::table('accounts')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Savannah Logistics SA',
                'kind' => 'enterprise',
                'status' => 'active',
                'website' => 'https://savannah-logistics.example',
                'country' => 'TG',
                'owner_id' => $opsMember->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $contact1 = DB::table('contacts')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account1,
                'name' => 'Dr. Yao Kodjo',
                'email' => 'y.kodjo@lome-academy.example',
                'phone' => '+228 90 11 22 33',
                'job_title' => 'Director of Operations',
                'consent_at' => now()->subDays(18),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $contact2 = DB::table('contacts')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account2,
                'name' => 'Marie Lawson',
                'email' => 'm.lawson@savannah-logistics.example',
                'phone' => '+228 91 44 55 66',
                'job_title' => 'Head of Digital',
                'consent_at' => now()->subDays(12),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $enquiry1 = DB::table('enquiries')->insertGetId([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'contact_id' => $contact1,
                'campaign_id' => $campaignId,
                'sender' => 'Dr. Yao Kodjo',
                'email' => 'y.kodjo@lome-academy.example',
                'needs' => 'We need a unified campus identity and parent admissions portal before September.',
                'received_at' => now()->subDays(14),
                'status' => 'converted',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('enquiries')->insert([
                'organization_id' => $org->id,
                'site_id' => $siteId,
                'contact_id' => $contact2,
                'campaign_id' => $campaignId,
                'sender' => 'Marie Lawson',
                'email' => 'm.lawson@savannah-logistics.example',
                'needs' => 'Requesting an estimate for a fleet control dashboard and executive reporting suite.',
                'received_at' => now()->subDays(2),
                'status' => 'new',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $pipelineId = DB::table('pipelines')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Studio Sales Pipeline',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $stageNew = DB::table('pipeline_stages')->insertGetId(['organization_id' => $org->id, 'pipeline_id' => $pipelineId, 'name' => 'Discovery', 'position' => 0, 'probability' => 20, 'created_at' => now(), 'updated_at' => now()]);
            $stageProp = DB::table('pipeline_stages')->insertGetId(['organization_id' => $org->id, 'pipeline_id' => $pipelineId, 'name' => 'Proposal', 'position' => 1, 'probability' => 60, 'created_at' => now(), 'updated_at' => now()]);
            $stageWon = DB::table('pipeline_stages')->insertGetId(['organization_id' => $org->id, 'pipeline_id' => $pipelineId, 'name' => 'Won', 'position' => 2, 'probability' => 100, 'created_at' => now(), 'updated_at' => now()]);

            $opp1 = DB::table('opportunities')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account1,
                'contact_id' => $contact1,
                'enquiry_id' => $enquiry1,
                'stage_id' => $stageWon,
                'owner_id' => $owner->id,
                'title' => 'Lomé Academy Identity & Portal',
                'needs' => 'Unified brand system and digital admissions portal',
                'outputs' => 'Brand manual, website, admissions portal',
                'forecast' => 17000000,
                'currency' => 'XOF',
                'expected_close' => now()->addDays(15)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $opp2 = DB::table('opportunities')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account2,
                'contact_id' => $contact2,
                'stage_id' => $stageProp,
                'owner_id' => $opsMember->id,
                'title' => 'Savannah Fleet Control Suite',
                'needs' => 'Real-time dispatch and executive KPI reporting',
                'outputs' => 'Operations web app and reporting suite',
                'forecast' => 12500000,
                'currency' => 'XOF',
                'expected_close' => now()->addDays(28)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('opportunities')->insert([
                'organization_id' => $org->id,
                'account_id' => $account2,
                'contact_id' => $contact2,
                'stage_id' => $stageNew,
                'owner_id' => $owner->id,
                'title' => 'Savannah Wayfinding Refresh',
                'needs' => 'Warehouse signage and safety graphics',
                'outputs' => 'Environmental design specs',
                'forecast' => 3800000,
                'currency' => 'XOF',
                'expected_close' => now()->addDays(45)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $proposal1 = DB::table('proposals')->insertGetId([
                'organization_id' => $org->id,
                'opportunity_id' => $opp1,
                'reference' => 'PR-2026-001',
                'revision' => 1,
                'currency' => 'XOF',
                'status' => 'accepted',
                'expires_on' => now()->addDays(30)->toDateString(),
                'terms' => '40% deposit, 40% beta milestone, 20% launch.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('proposals')->insert([
                'organization_id' => $org->id,
                'opportunity_id' => $opp2,
                'reference' => 'PR-2026-002',
                'revision' => 1,
                'currency' => 'XOF',
                'status' => 'shared',
                'expires_on' => now()->addDays(20)->toDateString(),
                'terms' => 'Net 30 upon milestone acceptance.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('proposal_lines')->insert([
                ['organization_id' => $org->id, 'proposal_id' => $proposal1, 'offer_id' => $offer1, 'description' => 'Complete Identity System', 'quantity' => 1, 'unit_price' => 4500000, 'tax_rate' => 18, 'position' => 0, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'proposal_id' => $proposal1, 'offer_id' => $offer2, 'description' => 'Custom Operations Portal', 'quantity' => 1, 'unit_price' => 12500000, 'tax_rate' => 18, 'position' => 1, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $contract1 = DB::table('contracts')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account1,
                'proposal_id' => $proposal1,
                'reference' => 'CT-2026-001',
                'starts' => now()->subDays(10)->toDateString(),
                'ends' => now()->addMonths(5)->toDateString(),
                'signed_at' => now()->subDays(10),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 5. Delivery, Portal & Support
            $project1 = DB::table('projects')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account1,
                'contract_id' => $contract1,
                'code' => 'LOM-01',
                'name' => 'Lomé Academy Platform',
                'manager_id' => $opsMember->id,
                'status' => 'active',
                'starts' => now()->subDays(10)->toDateString(),
                'ends' => now()->addDays(75)->toDateString(),
                'currency' => 'XOF',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $project2 = DB::table('projects')->insertGetId([
                'organization_id' => $org->id,
                'account_id' => $account2,
                'code' => 'SAV-02',
                'name' => 'Savannah Control Tower',
                'manager_id' => $owner->id,
                'status' => 'planning',
                'starts' => now()->addDays(5)->toDateString(),
                'ends' => now()->addDays(110)->toDateString(),
                'currency' => 'XOF',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $baseline1 = DB::table('project_baselines')->insertGetId([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'revision' => 1,
                'budget' => 14500000,
                'target_finish' => now()->addDays(75)->toDateString(),
                'quality_target' => 92,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('project_forecasts')->insert([
                'organization_id' => $org->id,
                'baseline_id' => $baseline1,
                'measured_on' => now()->toDateString(),
                'estimated_cost' => 14200000,
                'estimated_finish' => now()->addDays(72)->toDateString(),
                'quality_score' => 94,
                'explanation' => 'Ahead of baseline after reusing modular design tokens.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $phase1 = DB::table('project_phases')->insertGetId([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'name' => 'Discovery & Architecture',
                'position' => 0,
                'starts' => now()->subDays(10)->toDateString(),
                'ends' => now()->addDays(10)->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sprint1 = DB::table('sprints')->insertGetId([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'number' => 1,
                'goal' => 'Complete design system tokens, admissions flows, and bilingual navigation.',
                'starts' => now()->subDays(5)->toDateString(),
                'ends' => now()->addDays(9)->toDateString(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $colBacklog = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $project1, 'name' => 'Backlog', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $colProg = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $project1, 'name' => 'In progress', 'position' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $colReview = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $project1, 'name' => 'Review', 'position' => 2, 'created_at' => now(), 'updated_at' => now()]);
            $colDone = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $project1, 'name' => 'Done', 'position' => 3, 'created_at' => now(), 'updated_at' => now()]);

            DB::table('tasks')->insert([
                ['organization_id' => $org->id, 'project_id' => $project1, 'phase_id' => $phase1, 'sprint_id' => $sprint1, 'column_id' => $colDone, 'title' => 'Audit stakeholder requirements', 'description' => 'Interview admissions team and school leadership.', 'assignee_id' => $owner->id, 'priority' => 3, 'points' => 3, 'starts' => now()->subDays(9)->toDateString(), 'ends' => now()->subDays(4)->toDateString(), 'position' => 0, 'done_at' => now()->subDays(4), 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'project_id' => $project1, 'phase_id' => $phase1, 'sprint_id' => $sprint1, 'column_id' => $colProg, 'title' => 'Design bilingual admissions form', 'description' => 'Cover EN/FR validation states and mobile flow.', 'assignee_id' => $owner->id, 'priority' => 3, 'points' => 5, 'starts' => now()->subDays(2)->toDateString(), 'ends' => now()->addDays(4)->toDateString(), 'position' => 0, 'done_at' => null, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'project_id' => $project1, 'phase_id' => $phase1, 'sprint_id' => $sprint1, 'column_id' => $colReview, 'title' => 'Configure role matrix & portal access', 'description' => 'Verify client reviewer boundaries.', 'assignee_id' => $opsMember->id, 'priority' => 2, 'points' => 3, 'starts' => now()->subDays(1)->toDateString(), 'ends' => now()->addDays(2)->toDateString(), 'position' => 0, 'done_at' => null, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'project_id' => $project1, 'phase_id' => $phase1, 'sprint_id' => $sprint1, 'column_id' => $colBacklog, 'title' => 'Prepare launch training deck', 'description' => 'Onboarding slides for teachers and parents.', 'assignee_id' => $peopleMember->id, 'priority' => 1, 'points' => 2, 'starts' => now()->addDays(5)->toDateString(), 'ends' => now()->addDays(12)->toDateString(), 'position' => 0, 'done_at' => null, 'created_at' => now(), 'updated_at' => now()],
            ]);

            DB::table('project_risks')->insert([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'owner_id' => $opsMember->id,
                'description' => 'Late delivery of school photography assets may delay homepage sign-off.',
                'likelihood' => 3,
                'impact' => 4,
                'response' => 'Stage approved studio placeholders while final photography clears review.',
                'status' => 'open',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('deliverables')->insert([
                ['organization_id' => $org->id, 'project_id' => $project1, 'title' => 'Brand Identity Guidelines v1', 'due_on' => now()->addDays(14)->toDateString(), 'status' => 'in_review', 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'project_id' => $project2, 'title' => 'Control Tower Architecture Brief', 'due_on' => now()->addDays(21)->toDateString(), 'status' => 'draft', 'created_at' => now(), 'updated_at' => now()],
            ]);

            $portalAccessId = DB::table('portal_access')->insertGetId([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'contact_id' => $contact1,
                'user_id' => $clientUser->id,
                'can_approve' => true,
                'expires_at' => now()->addDays(90),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $threadId = DB::table('threads')->insertGetId([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'subject' => 'Sprint 1 Kickoff & Portal Review',
                'visibility' => 'client',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('messages')->insert([
                'organization_id' => $org->id,
                'thread_id' => $threadId,
                'sender_id' => $opsUser->id,
                'body' => 'Welcome to Sprint 1! The initial bilingual admissions wireframes are ready for review.',
                'sent_at' => now()->subHours(6),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tickets')->insert([
                'organization_id' => $org->id,
                'project_id' => $project1,
                'access_id' => $portalAccessId,
                'assigned_to' => $opsMember->id,
                'subject' => 'Add French subtitle export to handbook',
                'details' => 'Please ensure parent orientation downloads include both EN and FR PDF editions.',
                'priority' => 2,
                'status' => 'open',
                'respond_by' => now()->addDays(2),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // 6. Documents & Communications
            $brandId = DB::table('brand_profiles')->insertGetId([
                'organization_id' => $org->id,
                'name' => 'Elcomware Official Stationery',
                'footer' => 'Elcomware Studio · Lomé, Togo · hello@elcomware.com',
                'colors' => json_encode(['primary' => '#18202b', 'accent' => '#d4a853', 'paper' => '#f8f6f0'], JSON_THROW_ON_ERROR),
                'typography' => json_encode(['heading' => 'Montserrat', 'body' => 'Inter'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $templateId = DB::table('templates')->insertGetId([
                'organization_id' => $org->id,
                'brand_id' => $brandId,
                'kind' => 'letter',
                'name' => 'Executive Project Letter',
                'revision' => 1,
                'layout' => json_encode(['margin' => '24mm', 'header' => 'crest'], JSON_THROW_ON_ERROR),
                'body' => json_encode(['heading' => 'Project Update', 'salutation' => 'Dear Partner,'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $docId = DB::table('documents')->insertGetId([
                'organization_id' => $org->id,
                'template_id' => $templateId,
                'project_id' => $project1,
                'account_id' => $account1,
                'owner_id' => $owner->id,
                'kind' => 'letter',
                'title' => 'Lomé Academy Launch Readiness Letter',
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('document_versions')->insert([
                'organization_id' => $org->id,
                'document_id' => $docId,
                'revision' => 1,
                'editor_id' => $owner->id,
                'content' => json_encode(['body' => 'We confirm Sprint 1 milestones are tracking ahead of schedule with bilingual QA underway.'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('notifications')->insert([
                ['organization_id' => $org->id, 'member_id' => $owner->id, 'title' => 'New enquiry received', 'body' => 'Savannah Logistics requested a fleet control estimate.', 'link' => '/work/elcomware-studio/sales', 'read_at' => null, 'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2)],
                ['organization_id' => $org->id, 'member_id' => $owner->id, 'title' => 'Sprint 1 review scheduled', 'body' => 'Design bilingual admissions form is ready for QA.', 'link' => '/work/elcomware-studio/delivery', 'read_at' => null, 'created_at' => now()->subHours(5), 'updated_at' => now()->subHours(5)],
            ]);

            // 7. People & Payroll
            $posDir = DB::table('positions')->insertGetId(['organization_id' => $org->id, 'unit_id' => $directionUnit, 'title' => 'Executive Director', 'grade' => 'L1', 'description' => 'Leads strategy, client relationships and studio quality.', 'created_at' => now(), 'updated_at' => now()]);
            $posOps = DB::table('positions')->insertGetId(['organization_id' => $org->id, 'unit_id' => $deliveryUnit, 'title' => 'Lead Delivery Manager', 'grade' => 'L2', 'reports_to_id' => $posDir, 'description' => 'Owns sprint delivery, baselines and client portal updates.', 'created_at' => now(), 'updated_at' => now()]);
            $posEng = DB::table('positions')->insertGetId(['organization_id' => $org->id, 'unit_id' => $deliveryUnit, 'title' => 'Senior Product Designer', 'grade' => 'L3', 'reports_to_id' => $posOps, 'description' => 'Crafts interfaces, design tokens and accessibility standards.', 'created_at' => now(), 'updated_at' => now()]);

            $emp1 = DB::table('employees')->insertGetId(['organization_id' => $org->id, 'member_id' => $owner->id, 'staff_no' => 'EW-001', 'legal_name' => 'Amina Mensah', 'location_id' => $lomeId, 'hired_on' => now()->subYears(2)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $emp2 = DB::table('employees')->insertGetId(['organization_id' => $org->id, 'member_id' => $opsMember->id, 'staff_no' => 'EW-002', 'legal_name' => 'Kofi Agbeko', 'manager_id' => $emp1, 'location_id' => $lomeId, 'hired_on' => now()->subMonths(18)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            $emp3 = DB::table('employees')->insertGetId(['organization_id' => $org->id, 'member_id' => $peopleMember->id, 'staff_no' => 'EW-003', 'legal_name' => 'Nadia Ouedraogo', 'manager_id' => $emp1, 'location_id' => $lomeId, 'hired_on' => now()->subMonths(10)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

            $c1 = DB::table('employment_contracts')->insertGetId(['organization_id' => $org->id, 'employee_id' => $emp1, 'position_id' => $posDir, 'category' => 'permanent', 'starts' => now()->subYears(2)->toDateString(), 'base_pay' => 1450000, 'frequency' => 'monthly', 'currency' => 'XOF', 'created_at' => now(), 'updated_at' => now()]);
            $c2 = DB::table('employment_contracts')->insertGetId(['organization_id' => $org->id, 'employee_id' => $emp2, 'position_id' => $posOps, 'category' => 'permanent', 'starts' => now()->subMonths(18)->toDateString(), 'base_pay' => 980000, 'frequency' => 'monthly', 'currency' => 'XOF', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('employment_contracts')->insert(['organization_id' => $org->id, 'employee_id' => $emp3, 'position_id' => $posEng, 'category' => 'permanent', 'starts' => now()->subMonths(10)->toDateString(), 'base_pay' => 760000, 'frequency' => 'monthly', 'currency' => 'XOF', 'created_at' => now(), 'updated_at' => now()]);

            $vacId = DB::table('vacancies')->insertGetId(['organization_id' => $org->id, 'position_id' => $posEng, 'owner_id' => $peopleMember->id, 'opens_at' => now()->subDays(10)->toDateString(), 'closes_at' => now()->addDays(25)->toDateString(), 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            $hs1 = DB::table('hiring_stages')->insertGetId(['organization_id' => $org->id, 'vacancy_id' => $vacId, 'name' => 'Portfolio review', 'position' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $candId = DB::table('candidates')->insertGetId(['organization_id' => $org->id, 'full_name' => 'Sena Adom', 'email' => 'sena.adom@example.com', 'phone' => '+228 92 00 11 22', 'consent_at' => now()->subDays(5), 'retain_until' => now()->addYear()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('applications')->insert(['organization_id' => $org->id, 'vacancy_id' => $vacId, 'candidate_id' => $candId, 'stage_id' => $hs1, 'applied_at' => now()->subDays(4), 'outcome' => 'pending', 'created_at' => now(), 'updated_at' => now()]);

            $onbId = DB::table('onboarding_plans')->insertGetId(['organization_id' => $org->id, 'employee_id' => $emp3, 'owner_id' => $peopleMember->id, 'starts' => now()->subDays(10)->toDateString(), 'ends' => now()->addDays(20)->toDateString(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('onboarding_tasks')->insert(['organization_id' => $org->id, 'plan_id' => $onbId, 'owner_id' => $opsMember->id, 'title' => 'Complete security & workspace access walkthrough', 'due_on' => now()->addDays(3)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);

            DB::table('pay_components')->insert([
                ['organization_id' => $org->id, 'code' => 'BASE', 'label' => 'Base Salary', 'category' => 'earning', 'payer' => 'employee', 'taxable' => true, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'code' => 'CNSS_EE', 'label' => 'Social Security (Employee)', 'category' => 'deduction', 'payer' => 'employee', 'taxable' => false, 'created_at' => now(), 'updated_at' => now()],
            ]);

            $payApprovalId = DB::table('approval_requests')->insertGetId([
                'organization_id' => $org->id,
                'requested_by' => $owner->id,
                'requested_at' => now()->subDays(1),
                'subject' => 'Monthly Pay Run — '.now()->format('M Y'),
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('approval_steps')->insert([
                'organization_id' => $org->id,
                'request_id' => $payApprovalId,
                'sequence' => 1,
                'approver_id' => $peopleMember->id,
                'decision' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $runId = DB::table('pay_runs')->insertGetId(['organization_id' => $org->id, 'starts' => now()->startOfMonth()->toDateString(), 'ends' => now()->endOfMonth()->toDateString(), 'currency' => 'XOF', 'status' => 'draft', 'prepared_by' => $owner->id, 'approval_id' => $payApprovalId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('payslips')->insert([
                ['organization_id' => $org->id, 'run_id' => $runId, 'contract_id' => $c1, 'gross' => 1450000, 'deductions' => 145000, 'net' => 1305000, 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'run_id' => $runId, 'contract_id' => $c2, 'gross' => 980000, 'deductions' => 98000, 'net' => 882000, 'created_at' => now(), 'updated_at' => now()],
            ]);

            // 8. Strategy & Performance
            $spId = DB::table('strategic_plans')->insertGetId(['organization_id' => $org->id, 'name' => 'Elcomware 2026–2028 Horizon', 'starts' => '2026-01-01', 'ends' => '2028-12-31', 'purpose' => 'Build enduring systems and workspaces that respect human attention.', 'status' => 'active', 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            $apId = DB::table('annual_plans')->insertGetId(['organization_id' => $org->id, 'plan_id' => $spId, 'year' => 2026, 'unit_id' => $directionUnit, 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            $obj1 = DB::table('objectives')->insertGetId(['organization_id' => $org->id, 'annual_plan_id' => $apId, 'pillar' => 'people', 'title' => 'Grow studio retention above 92%', 'owner_id' => $peopleMember->id, 'weight' => 30, 'due_on' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
            $obj2 = DB::table('objectives')->insertGetId(['organization_id' => $org->id, 'annual_plan_id' => $apId, 'pillar' => 'process', 'title' => 'Ship 95% of sprints on baseline', 'owner_id' => $opsMember->id, 'weight' => 40, 'due_on' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('objectives')->insert(['organization_id' => $org->id, 'annual_plan_id' => $apId, 'pillar' => 'purpose', 'title' => 'Reach 40% recurring institutional revenue', 'owner_id' => $owner->id, 'weight' => 30, 'due_on' => '2026-12-31', 'created_at' => now(), 'updated_at' => now()]);

            $ind1 = DB::table('indicators')->insertGetId(['organization_id' => $org->id, 'objective_id' => $obj2, 'name' => 'On-time sprint completion', 'unit' => '%', 'baseline' => 78, 'target' => 95, 'direction' => 'increase', 'cadence' => 'monthly', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('measurements')->insert(['organization_id' => $org->id, 'indicator_id' => $ind1, 'period_end' => now()->subDays(1)->toDateString(), 'actual' => 89, 'recorded_by' => $opsMember->id, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('stakeholders')->insert(['organization_id' => $org->id, 'name' => 'Client Leadership', 'kind' => 'customer', 'created_at' => now(), 'updated_at' => now()]);

            $cycleId = DB::table('review_cycles')->insertGetId(['organization_id' => $org->id, 'name' => '2026 Mid-Year Review', 'annual_plan_id' => $apId, 'starts' => '2026-06-01', 'ends' => '2026-07-15', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $bandExceed = DB::table('rating_bands')->insertGetId(['organization_id' => $org->id, 'cycle_id' => $cycleId, 'label' => 'Exceeds', 'minimum' => 85, 'maximum' => 100, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('rating_bands')->insert(['organization_id' => $org->id, 'cycle_id' => $cycleId, 'label' => 'Meets', 'minimum' => 65, 'maximum' => 84.99, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('appraisals')->insert(['organization_id' => $org->id, 'cycle_id' => $cycleId, 'employee_id' => $emp2, 'manager_id' => $emp1, 'status' => 'draft', 'final_score' => 88.5, 'band_id' => $bandExceed, 'created_at' => now(), 'updated_at' => now()]);

            // 9. Finance & Operations
            $poApprovalId = DB::table('approval_requests')->insertGetId([
                'organization_id' => $org->id,
                'requested_by' => $opsMember->id,
                'requested_at' => now()->subDays(8),
                'subject' => 'Purchase Order PO-2026-001 — Staging Cluster',
                'status' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('approval_steps')->insert([
                'organization_id' => $org->id,
                'request_id' => $poApprovalId,
                'sequence' => 1,
                'approver_id' => $owner->id,
                'decision' => 'approved',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $poId = DB::table('purchase_orders')->insertGetId(['organization_id' => $org->id, 'vendor_id' => $account2, 'project_id' => $project1, 'reference' => 'PO-2026-001', 'approval_id' => $poApprovalId, 'status' => 'approved', 'currency' => 'XOF', 'ordered_on' => now()->subDays(8)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('purchase_lines')->insert(['organization_id' => $org->id, 'order_id' => $poId, 'description' => 'Cloud infrastructure & staging cluster (annual)', 'quantity' => 1, 'unit_price' => 1200000, 'created_at' => now(), 'updated_at' => now()]);

            $entityId = DB::table('legal_entities')->where('organization_id', $org->id)->where('is_primary', true)->value('id');
            $fpId = DB::table('fiscal_periods')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'starts' => '2026-01-01', 'ends' => '2026-12-31', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
            $acctCash = DB::table('ledger_accounts')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'role' => 'cash', 'code' => '1000', 'name' => 'Operating Cash', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $acctAr = DB::table('ledger_accounts')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'role' => 'receivable', 'code' => '1200', 'name' => 'Accounts Receivable', 'category' => 'asset', 'normal_side' => 'debit', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $acctRev = DB::table('ledger_accounts')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'role' => 'sales', 'code' => '4000', 'name' => 'Studio Services Revenue', 'category' => 'income', 'normal_side' => 'credit', 'active' => true, 'created_at' => now(), 'updated_at' => now()]);

            $jeId = DB::table('journal_entries')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'journal_code' => 'VT', 'period_id' => $fpId, 'reference' => 'JE-2026-001', 'transaction_date' => now()->subDays(6)->toDateString(), 'description' => 'Lomé Academy deposit invoice', 'currency' => 'XOF', 'status' => 'posted', 'posted_by' => $owner->id, 'posted_at' => now()->subDays(6), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('journal_lines')->insert([
                ['organization_id' => $org->id, 'entry_id' => $jeId, 'ledger_account_id' => $acctAr, 'project_id' => $project1, 'unit_id' => $deliveryUnit, 'debit' => 6800000, 'credit' => 0, 'memo' => '40% deposit receivable', 'created_at' => now(), 'updated_at' => now()],
                ['organization_id' => $org->id, 'entry_id' => $jeId, 'ledger_account_id' => $acctRev, 'project_id' => $project1, 'unit_id' => $deliveryUnit, 'debit' => 0, 'credit' => 6800000, 'memo' => '40% deposit revenue', 'created_at' => now(), 'updated_at' => now()],
            ]);

            $invId = DB::table('invoices')->insertGetId(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'account_id' => $account1, 'project_id' => $project1, 'reference' => 'INV-2026-001', 'issued_on' => now()->subDays(6)->toDateString(), 'due_on' => now()->addDays(24)->toDateString(), 'currency' => 'XOF', 'status' => 'issued', 'entry_id' => $jeId, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('invoice_lines')->insert(['organization_id' => $org->id, 'invoice_id' => $invId, 'description' => 'Project Deposit (40%) — Lomé Academy Platform', 'offer_id' => $offer2, 'quantity' => 1, 'unit_price' => 6800000, 'tax_rate' => 0, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('bank_accounts')->insert(['organization_id' => $org->id, 'legal_entity_id' => $entityId, 'ledger_account_id' => $acctCash, 'name' => 'Ecobank Togo Operating', 'currency' => 'XOF', 'masked_number' => '•••• 4821', 'created_at' => now(), 'updated_at' => now()]);

            // 10. Integrations & Reporting
            $intId = DB::table('integrations')->insertGetId(['organization_id' => $org->id, 'provider' => 'github', 'name' => 'Elcomware GitHub Org', 'secret_reference' => 'vault://elcomware/github-token', 'status' => 'active', 'owner_id' => $opsMember->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('integrations')->insert(['organization_id' => $org->id, 'provider' => 'slack', 'name' => 'Studio Alerts', 'secret_reference' => 'vault://elcomware/slack-webhook', 'status' => 'active', 'owner_id' => $owner->id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('sync_events')->insert(['organization_id' => $org->id, 'integration_id' => $intId, 'external_key' => 'gh-pr-101', 'direction' => 'inbound', 'topic' => 'pull_request.merged', 'attempts' => 1, 'status' => 'delivered', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('outbox_events')->insert(['organization_id' => $org->id, 'topic' => 'invoice.issued', 'event_key' => (string) Str::uuid(), 'payload' => json_encode(['reference' => 'INV-2026-001'], JSON_THROW_ON_ERROR), 'queued_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

            $repId = DB::table('reports')->insertGetId(['organization_id' => $org->id, 'name' => 'Executive Pipeline Overview', 'owner_id' => $owner->id, 'source' => 'sales_pipeline', 'chart_type' => 'ring', 'filters' => json_encode([], JSON_THROW_ON_ERROR), 'scope' => 'organization', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('report_runs')->insert(['organization_id' => $org->id, 'report_id' => $repId, 'requested_by' => $owner->id, 'generated_at' => now()->subHour(), 'parameters' => json_encode([], JSON_THROW_ON_ERROR), 'status' => 'completed', 'created_at' => now(), 'updated_at' => now()]);
            // 11. The shared media library is seeded by the Media module's own seeder.
        });
    }

    private function seedUser(string $name, string $email): User
    {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        // DatabaseSeeder's factory user is "Test User": give it the demo name.
        if ($user->name === 'Test User' && $user->name !== $name) {
            $user->forceFill(['name' => $name])->save();
        }

        return $user;
    }

    private function addMember(Organization $org, User $user, string $displayName, string $roleCode, Membership $granter): Membership
    {
        return app(OrganizationProvisioning::class)->addMember($org, $user, $displayName, $roleCode, $granter);
    }
}
