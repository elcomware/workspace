<?php

namespace Modules\Marketing\Database\Seeders;

use App\Contracts\Publishing\SiteContent;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Modules\Marketing\Models\Campaign;

class MarketingDatabaseSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DemoData::assertAllowed();

        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        if (! $org) {
            return;
        }
        $owner = Membership::query()->where('organization_id', $org->id)->where('status', 'active')->oldest('id')->first();
        if (! $owner) {
            return;
        }
        $plans = [
            '/journal/brand-guide' => ['A consistent school identity', 'LinkedIn', 1, 'ready'],
            '/journal/handoffs' => ['How teams share an enquiry', 'Email', 5, 'planned'],
        ];
        foreach (app(SiteContent::class)->contentItems($org->id) as $item) {
            if (! $item->published || $item->kind !== 'article' || ! isset($plans[$item->publicPath])) {
                continue;
            }
            [$name,$channel,$days,$status] = $plans[$item->publicPath];
            Campaign::query()->firstOrCreate(['organization_id' => $org->id, 'name' => $name], [
                'article_id' => $item->id, 'channel' => $channel, 'owner_id' => $owner->id, 'budget' => '0', 'currency' => $org->currency,
                'starts' => today()->addDays($days), 'status' => $status,
            ]);
        }
    }
}
