<?php

use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Models\Membership;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Models\OrderReceivablePolicy;
use Modules\Finance\Models\ProviderClearingPolicyVersion;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

final class AutomaticCheckoutPolicyScreenTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_contextual_policy_configuration_uses_current_mapping_and_protected_independent_review_without_enabling_checkout(): void
    {
        [$org, $buyer, $order, $reservation, $actor] = $this->fileFixture('automatic-policy-screen');
        config(['finance-hosted-checkout.automatic_preparation_enabled' => false]);
        $income = OrderReceivablePolicy::query()->sole();
        $clearing = ProviderClearingPolicyVersion::query()->sole();
        $reviewer = Membership::query()->whereKey($income->reviewer_id)->firstOrFail();
        $context = new CheckoutContext($clearing->provider, $clearing->merchant, $clearing->mode);
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $base = "/work/{$org->slug}/finance/automatic-checkout-policies";
        $source = $base."/mappings/{$income->id}";
        $entity = $order->sellerId;
        $this->getJson($base.'?entity='.$entity)->assertNotFound();
        $this->actingAs($actor->user);
        $this->getJson($base.'?entity='.$entity)->assertOk()->assertJsonPath('executionEnabled', false)->assertJsonCount(0, 'rows');
        $this->getJson($source.'/options?entity=999999')->assertNotFound();
        $options = $this->getJson($source.'/options?entity='.$entity)->assertOk()->assertJsonPath('source.reference', $order->reference)
            ->assertJsonPath('income.id', $income->id)->assertJsonPath('tax.activationId', $income->activation_id)->assertJsonPath('clearing.id', $clearing->id)->assertJsonPath('clearing.mode', 'sandbox')
            ->assertJsonMissingPath('clearing.merchant')->assertJsonMissingPath('binding')->assertJsonPath('blocked', false)->json();
        $data = ['entity' => $entity, 'handle' => $options['handle'], 'from' => $options['starts'], 'to' => $options['ends'], 'due_days' => 0, 'locale' => 'fr', 'reviewer_id' => $reviewer->id];
        $this->postJson($source, [...$data, 'clearing_policy_id' => $clearing->id])->assertUnprocessable();
        $this->postJson($source, [...$data, 'reviewer_id' => $actor->id])->assertUnprocessable();
        $this->postJson($source, [...$data, 'to' => now()->addYears(2)->toDateString()])->assertUnprocessable();
        $this->postJson($source, [...$data, 'due_days' => 366])->assertUnprocessable();
        $payments = DB::table('payments')->count();
        $invoices = DB::table('invoices')->count();
        $journals = DB::table('journal_entries')->count();
        $id = $this->postJson($source, $data)->assertCreated()->json('id');
        $this->getJson($base.'?entity='.$entity)->assertOk()->assertJsonPath('rows.0.status', 'pending')->assertJsonPath('rows.0.canReview', false)
            ->assertJsonMissingPath('rows.0.binding')->assertJsonMissingPath('rows.0.merchant');
        $this->postJson($source, $data)->assertUnprocessable();
        $this->getJson($base."/{$id}/review?entity=".$entity)->assertNotFound();
        $this->actingAs($reviewer->user);
        $read = $this->getJson($base."/{$id}/review?entity=".$entity)->assertOk()->assertJsonPath('canApprove', true)->assertJsonPath('row.locale', 'fr')->assertJsonPath('row.dueDays', 0)->assertJsonMissingPath('binding')->assertJsonMissingPath('row.merchant')->json('reviewHandle');
        $this->postJson($base."/{$id}/decide", ['entity' => $entity, 'review' => $read, 'decision' => 'approved'])->assertOk()->assertJsonPath('status', 'approved');
        expect(DB::transaction(fn () => app(AutomaticCheckoutPolicies::class)->lockForOrder($org, $order)))->toBeNull();
        $this->actingAs($actor->user)->postJson($base."/{$id}/revoke", ['entity' => $entity])->assertOk()->assertJsonPath('status', 'revoked');
        $this->getJson($base.'?entity='.$entity)->assertOk()->assertJsonPath('rows.0.status', 'revoked')->assertJsonPath('executionEnabled', false);
        expect(AutomaticCheckoutPolicy::query()->count())->toBe(1);
        expect(DB::table('payments')->count())->toBe($payments)->and(DB::table('invoices')->count())->toBe($invoices)->and(DB::table('journal_entries')->count())->toBe($journals);
        Http::assertNothingSent();
    }
}
