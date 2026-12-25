<?php

use App\Contracts\Commerce\CheckoutConfigurationIdentity;
use App\Contracts\Commerce\CheckoutContext;
use App\Models\Membership;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\OrderReceivablePolicy;
use Modules\Finance\Models\ProviderClearingPolicyVersion;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Commerce\HostedCheckoutFileFixture;
use Tests\TestCase;

final class AutomaticCheckoutPolicyTest extends TestCase
{
    use DatabaseTruncation, HostedCheckoutFileFixture;

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->truncateDatabaseTables();
        }
        parent::tearDown();
    }

    public function test_only_independently_reviewed_exact_current_digital_scope_can_authorize_preparation(): void
    {
        [$org, , $order, , $actor] = $this->fileFixture('automatic-policy');
        $income = OrderReceivablePolicy::query()->sole();
        $clearing = ProviderClearingPolicyVersion::query()->sole();
        $reviewer = Membership::query()->whereKey($income->reviewer_id)->firstOrFail();
        $context = new CheckoutContext($clearing->provider, $clearing->merchant, $clearing->mode);
        $this->mock(CheckoutConfigurationIdentity::class, fn ($mock) => $mock->shouldReceive('forCurrency')->with('XOF')->andReturn($context));
        $policies = app(AutomaticCheckoutPolicies::class);
        $submit = fn (?int $previous = null) => $policies->submit($org, $actor, $order->orderId, $income->id, $clearing->id, now()->toDateString(), now()->addDays(10)->toDateString(), 0, 'fr', $reviewer->id, $previous);
        expect(fn () => $policies->submit($org, $actor, $order->orderId, $income->id, $clearing->id, now()->toDateString(), now()->addDays(30)->toDateString(), 0, 'fr', $reviewer->id, null))->toThrow(ValidationException::class);
        $policy = $submit();
        expect($policy->status)->toBe('pending')->and($policy->version)->toBe(1);
        config(['finance-hosted-checkout.automatic_preparation_enabled' => true]);
        expect(DB::transaction(fn () => $policies->lockForOrder($org, $order)))->toBeNull();
        expect(fn () => $policies->decide($org, $actor, $policy->id, $policy->binding, 'approved'))->toThrow(HttpException::class);
        expect($policies->review($org, $reviewer, $policy->id)['canApprove'])->toBeTrue();
        $policy = $policies->decide($org, $reviewer, $policy->id, $policy->binding, 'approved');
        expect($policy->status)->toBe('approved');
        expect(DB::transaction(fn () => $policies->lockForOrder($org, $order))?->id)->toBe($policy->id);
        $this->travel(11)->days();
        expect(DB::transaction(fn () => $policies->lockForOrder($org, $order)))->toBeNull();
        $this->travel(-11)->days();
        config(['finance-hosted-checkout.automatic_preparation_enabled' => false]);
        expect(DB::transaction(fn () => $policies->lockForOrder($org, $order)))->toBeNull();
        config(['finance-hosted-checkout.automatic_preparation_enabled' => true]);
        expect(fn () => $submit())->toThrow(ValidationException::class);
        $policies->revoke($org, $actor, $policy->id);
        expect(DB::transaction(fn () => $policies->lockForOrder($org, $order)))->toBeNull();
        $next = $submit($policy->id);
        expect($next->version)->toBe(2)->and($next->predecessor_id)->toBe($policy->id);
        Http::assertNothingSent();
    }
}
