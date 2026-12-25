<?php

namespace Modules\Finance\Providers;

use App\Contracts\Calendar\AccountingYearEvidence;
use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\ProviderCaptureCompletion;
use App\Contracts\Commerce\VerifiedProviderCaptures;
use App\Contracts\Finance\BillingLedger;
use App\Contracts\Finance\BuyerPaymentReceipt;
use App\Contracts\Finance\ClientInvoices;
use App\Contracts\Finance\EntityMonetaryEvidence;
use App\Contracts\Finance\OrderAccessHolds;
use App\Contracts\Finance\OrderBilling;
use App\Contracts\Finance\OrderSettlementAuthority;
use App\Contracts\Finance\ProjectExpenses;
use App\Contracts\Finance\ProviderClearingPolicies;
use App\Contracts\Finance\Receivables;
use App\Contracts\Finance\ReceivingInstructions;
use App\Contracts\Finance\TrainingCheckoutAvailability;
use App\Contracts\Finance\TrainingPaymentEvidence;
use App\Contracts\Portal\ClientDocumentSource;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Finance\Console\ApplyChart;
use Modules\Finance\Console\RecheckHostedCheckouts;
use Modules\Finance\Console\ReconcileProviderCaptureCompletion;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Models\Voucher;
use Modules\Finance\Services\ClientInvoiceDocumentIndex;
use Modules\Finance\Services\Contracts\ApprovedProviderClearingPolicies;
use Modules\Finance\Services\Contracts\ApprovedReceivingInstructions;
use Modules\Finance\Services\Contracts\FinanceAccountingYearEvidence;
use Modules\Finance\Services\Contracts\FinanceBillingLedger;
use Modules\Finance\Services\Contracts\FinanceBuyerCheckout;
use Modules\Finance\Services\Contracts\FinanceBuyerPaymentReceipt;
use Modules\Finance\Services\Contracts\FinanceMediaSpace;
use Modules\Finance\Services\Contracts\FinanceMonetaryEvidence;
use Modules\Finance\Services\Contracts\FinanceOrderAccessHolds;
use Modules\Finance\Services\Contracts\FinanceOrderBilling;
use Modules\Finance\Services\Contracts\FinanceOrderSettlementAuthority;
use Modules\Finance\Services\Contracts\FinanceReceivables;
use Modules\Finance\Services\Contracts\FinanceTrainingCheckoutAvailability;
use Modules\Finance\Services\Contracts\FinanceTrainingPaymentEvidence;
use Modules\Finance\Services\Contracts\FinanceVerifiedProviderCaptures;
use Modules\Finance\Services\Contracts\IssuedClientInvoices;
use Modules\Finance\Services\Contracts\ScheduleProviderCaptureCompletion;
use Modules\Finance\Services\PostedProjectExpenses;
use Nwidart\Modules\Support\ModuleServiceProvider;

class FinanceServiceProvider extends ModuleServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $bindings = [
        ClientInvoices::class => IssuedClientInvoices::class,
        EntityMonetaryEvidence::class => FinanceMonetaryEvidence::class,
        ProjectExpenses::class => PostedProjectExpenses::class,
        Receivables::class => FinanceReceivables::class,
        BillingLedger::class => FinanceBillingLedger::class,
        OrderAccessHolds::class => FinanceOrderAccessHolds::class,
        ProviderClearingPolicies::class => ApprovedProviderClearingPolicies::class,
        VerifiedProviderCaptures::class => FinanceVerifiedProviderCaptures::class,
        ProviderCaptureCompletion::class => ScheduleProviderCaptureCompletion::class,
        OrderBilling::class => FinanceOrderBilling::class,
        BuyerCheckout::class => FinanceBuyerCheckout::class,
        OrderSettlementAuthority::class => FinanceOrderSettlementAuthority::class,
        TrainingPaymentEvidence::class => FinanceTrainingPaymentEvidence::class,
        TrainingCheckoutAvailability::class => FinanceTrainingCheckoutAvailability::class,
        BuyerPaymentReceipt::class => FinanceBuyerPaymentReceipt::class,
        ReceivingInstructions::class => ApprovedReceivingInstructions::class,
    ];

    /** @var array<int, class-string> */
    protected array $commands = [ApplyChart::class, RecheckHostedCheckouts::class, ReconcileProviderCaptureCompletion::class];

    protected string $name = 'Finance';

    protected string $nameLower = 'finance';

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    public function register(): void
    {
        parent::register();
        $this->app->tag([ClientInvoiceDocumentIndex::class], ClientDocumentSource::TAG);

        $this->app->tag([FinanceMediaSpace::class], 'media.space_providers');
        $this->app->tag([FinanceAccountingYearEvidence::class], AccountingYearEvidence::TAG);
    }

    public function boot(): void
    {
        parent::boot();

        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('finance:reconcile-provider-captures')->everyFiveMinutes()->withoutOverlapping();
            $schedule->command('finance:recheck-hosted-checkouts')->everyMinute()->withoutOverlapping()
                ->when(static fn (): bool => config('finance-hosted-checkout.confirmation_enabled') === true
                    && config('finance-hosted-checkout.reconciliation_enabled') === true);
        });

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'invoice' => Invoice::class,
            'voucher' => Voucher::class,
        ]);
    }
}
