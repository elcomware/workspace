<?php

namespace Modules\Sales\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Sales\Models\Enquiry;
use Tests\TestCase;

final class ContactDuplicateAdvisoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_targeted_checks_return_only_flags_and_keep_existing_match_semantics(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic Contacts', 'contacts-check');
        $other = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Other Contacts', 'other-contacts-check');
        foreach ([
            [$org, 'email', 'EMAIL@example.test', '  ÉCOLE réseau  ', 'new'],
            [$org, 'phone', '00228 (90) 12-34.56', 'Phone brief', 'lost'],
            [$org, 'email', 'Kelvin@example.test', '  ΚΟΣ  ', 'new'],
            [$org, 'email', 'private@example.test', 'Historical brief must not be projected', 'new'],
            [$other, 'email', 'foreign@example.test', 'Other tenant', 'new'],
        ] as [$tenant, $channel, $contact, $brief, $status]) {
            $row = ['organization_id' => $tenant->id, 'owner_id' => $tenant->memberships()->firstOrFail()->id, 'sender' => 'Synthetic',
                'channel' => $channel, 'needs' => $brief, 'status' => $status, 'received_at' => now(), 'brief' => [],
                $channel === 'email' ? 'email' : 'phone' => $contact];
            Enquiry::query()->create($row);
        }
        $url = '/work/contacts-check/sales/duplicate-advisory';
        $this->actingAs($owner);
        $this->postJson($url, ['contacts' => ['email@example.test', '+228 9012 3456', 'kelvin@example.test', 'foreign@example.test']])
            ->assertOk()->assertExactJson(['matches' => [0, 1, 2]])->assertHeader('Cache-Control', 'no-store, private');
        foreach ([
            ['Email@example.test', 'école réseau', true],
            ['email@example.test', 'different brief', false],
            ['+228 (90) 12 34 56', 'PHONE BRIEF', true],
            ['kelvin@example.test', 'κος', true],
            ['foreign@example.test', 'Other tenant', false],
            ['0012345', 'Short international input accepted only by the single form', false],
            ['local@intranet', 'Single form permits email without a dotted host', false],
        ] as [$address, $brief, $expected]) {
            $this->postJson($url, ['contacts' => [$address], 'brief' => $brief])
                ->assertOk()->assertExactJson(['matches' => $expected ? [0] : []]);
        }
        $this->postJson($url, ['contacts' => array_fill(0, 101, 'email@example.test')])->assertUnprocessable();
        $this->postJson($url, ['contacts' => ['email@example.test', 'other@example.test'], 'brief' => 'test'])->assertUnprocessable();
        $this->postJson($url, ['contacts' => ['unexpected raw text']])->assertUnprocessable();
        $this->assertSame(5, DB::table('enquiries')->count());
    }

    public function test_invalid_html_form_never_flashes_or_echoes_the_entered_contact_and_brief(): void
    {
        $owner = User::factory()->create();
        app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic no-flash', 'contacts-no-flash');
        $contact = 'SENSITIVE-SYNTHETIC-NOT-AN-ADDRESS';
        $brief = 'Synthetic private brief must not echo';
        $response = $this->actingAs($owner)->post('/work/contacts-no-flash/sales/duplicate-advisory', [
            'contacts' => [$contact], 'brief' => $brief,
        ], ['Accept' => 'text/html']);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors('contacts.0')
            ->assertSessionMissing('_old_input')
            ->assertDontSee($contact, false)->assertDontSee($brief, false);
    }

    public function test_exhausted_candidate_budget_is_explicit_not_a_false_clear(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic bound', 'contacts-bound');
        $row = ['organization_id' => $org->id, 'owner_id' => $org->memberships()->firstOrFail()->id,
            'sender' => 'Synthetic', 'channel' => 'email', 'email' => 'crowded@example.test',
            'needs' => 'Other prior brief', 'status' => 'new', 'received_at' => now(), 'brief' => '{}'];
        foreach (array_chunk(array_fill(0, 2001, $row), 200) as $rows) {
            DB::table('enquiries')->insert($rows);
        }

        $url = '/work/contacts-bound/sales/duplicate-advisory';
        $this->actingAs($owner)->postJson($url, ['contacts' => ['crowded@example.test'], 'brief' => 'Unseen brief'])
            ->assertServiceUnavailable()->assertExactJson(['matches' => null])->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($url, ['contacts' => ['crowded@example.test']])->assertOk()->assertExactJson(['matches' => [0]]);
    }

    public function test_read_member_cannot_probe_and_old_partial_returns_no_duplicate_history(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic deny', 'contacts-deny');
        $member = User::factory()->create();
        Membership::create(['organization_id' => $org->id, 'user_id' => $member->id, 'status' => 'active']);
        $this->actingAs($member)->postJson('/work/contacts-deny/sales/duplicate-advisory', ['contacts' => ['email@example.test']])->assertForbidden();
        $this->actingAs($owner)->get('/work/contacts-deny/sales?view=contacts', [
            'X-Inertia' => 'true', 'X-Inertia-Version' => Inertia::getVersion(),
            'X-Inertia-Partial-Component' => 'sales/index', 'X-Inertia-Partial-Data' => 'duplicateChecks',
        ])->assertOk()->assertJsonMissingPath('props.duplicateChecks');
    }
}
