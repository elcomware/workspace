<?php

namespace Modules\Sales\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\Enquiry;
use Modules\Sales\Services\ImportContactMatches;
use Tests\TestCase;

final class LeadImportDuplicateBudgetTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_does_not_hydrate_unrelated_contact_history(): void
    {
        if (getenv('WORKSPACE_EXPECT_PG') === '1') {
            $this->assertSame('pgsql', DB::getDriverName());
        }
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic import', 'import-budget');
        $actor = $org->memberships()->firstOrFail();
        $row = ['organization_id' => $org->id, 'owner_id' => $actor->id, 'sender' => 'Synthetic', 'channel' => 'email', 'email' => 'unrelated@example.test', 'needs' => 'Prior brief', 'status' => 'lost', 'received_at' => now(), 'brief' => '{}'];
        $this->actingAs($owner);
        $previous = 0;
        $retrieved = 0;
        Enquiry::retrieved(function () use (&$retrieved): void {
            $retrieved++;
        });
        foreach ([25, 500, 10000] as $size) {
            foreach (array_chunk(array_fill(0, $size - $previous - 1, $row), 200) as $rows) {
                DB::table('enquiries')->insert($rows);
            }
            $target = 'duplicate-'.$size.'@example.test';
            DB::table('enquiries')->insert(array_replace($row, ['email' => strtoupper($target)]));
            $previous = $size;
            $retrieved = 0;
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->post("/work/{$org->slug}/sales/leads/import", [
                'rows' => [['name' => 'New lead', 'contact' => $target, 'need' => 'Synthetic brief']],
                'owner_id' => $actor->id, 'service' => 'identity', 'follow_up' => '2026-12-22',
            ])->assertSessionHasErrors('rows.0.contact');
            DB::disableQueryLog();
            $reads = collect(DB::getQueryLog())->filter(function (array $read): bool {
                $sql = strtolower($read['query']);

                return str_contains($sql, 'from "enquiries"') && str_contains($sql, '"email"') && str_contains($sql, '"phone"') && str_starts_with($sql, 'select');
            });
            $this->assertNotEmpty($reads);
            $returned = $reads->sum(fn (array $read): int => count(DB::select($read['query'], $read['bindings'])));
            DB::flushQueryLog();
            $this->assertLessThanOrEqual(1, $retrieved, "History hydration for {$size} rows");
            $this->assertLessThanOrEqual(1, $returned, "Historical rows returned for {$size} records");
            fwrite(STDOUT, "Lead import historical rows {$size}: returned {$returned}, hydrated {$retrieved} (".DB::getDriverName().")\n");
            $this->assertSame($size, DB::table('enquiries')->where('organization_id', $org->id)->count());
        }
    }

    public function test_raw_historical_contact_semantics_are_preserved_without_advisory_normalization(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic parity', 'import-parity');
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other parity', 'other-import-parity');
        $row = ['organization_id' => $org->id, 'owner_id' => $org->memberships()->firstOrFail()->id, 'sender' => 'Synthetic', 'channel' => 'email', 'needs' => 'Prior brief', 'status' => 'lost', 'received_at' => now(), 'brief' => '{}'];
        DB::table('enquiries')->insert([
            $row + ['email' => 'EMAIL@example.test', 'phone' => '00228 (90) 12-34.56'],
            $row + ['email' => ' Kelvin@example.test ', 'phone' => "0123\n"],
            $row + ['email' => '0', 'phone' => '.'],
            $row + ['email' => '  weird@example.test  ', 'phone' => ' +00999'],
            array_replace($row, ['organization_id' => $other->id, 'owner_id' => $other->memberships()->firstOrFail()->id, 'email' => 'foreign@example.test', 'phone' => null]),
        ]);
        $contacts = ['email@example.test', '+228 9012 3456', '0123', '0', '.', 'weird@example.test', 'kelvin@example.test', '+00999', 'foreign@example.test'];
        $expected = ['email@example.test', '22890123456', '0123', '0', '', 'weird@example.test'];
        if (DB::getDriverName() === 'sqlite') {
            DB::table('enquiries')->insert($row + ['email' => "\0nul@example.test\0", 'phone' => null]);
            $contacts[] = 'nul@example.test';
            $expected[] = 'nul@example.test';
        }
        $matches = app(ImportContactMatches::class)->known($org->id, $contacts);
        $keys = array_map(strval(...), array_keys($matches));
        sort($keys);
        sort($expected);
        $this->assertSame($expected, $keys);
    }

    public function test_duplicate_in_batch_rolls_back_prior_row_and_other_tenant_does_not_block(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic batch', 'import-batch');
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other batch', 'other-import-batch');
        $actor = $org->memberships()->firstOrFail();
        DB::table('enquiries')->insert(['organization_id' => $other->id, 'owner_id' => $other->memberships()->firstOrFail()->id, 'sender' => 'Synthetic', 'channel' => 'email', 'email' => 'same@example.test', 'needs' => 'Other brief', 'status' => 'new', 'received_at' => now(), 'brief' => '{}']);
        $row = ['name' => 'Synthetic', 'contact' => 'same@example.test', 'need' => 'New brief'];
        $payload = ['owner_id' => $actor->id, 'service' => 'identity', 'follow_up' => '2026-12-22'];
        $this->actingAs($owner)->post("/work/{$org->slug}/sales/leads/import", $payload + ['rows' => [$row, array_replace($row, ['contact' => 'SAME@example.test'])]])
            ->assertSessionHasErrors('rows.1.contact');
        $this->assertSame(0, DB::table('enquiries')->where('organization_id', $org->id)->count());
        $this->post("/work/{$org->slug}/sales/leads/import", $payload + ['rows' => [$row]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('enquiries')->where('organization_id', $org->id)->count());
        $this->assertSame(1, DB::table('enquiries')->where('organization_id', $other->id)->count());
    }
}
