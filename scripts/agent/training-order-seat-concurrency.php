<?php

use App\Contracts\Access\LegalEntities;
use App\Contracts\Sales\TrainingOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\PublishPurchasePolicy;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Actions\SavePurchasePolicyDraft;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Learning\Actions\ConfigurePaidLearningOffering;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Services\TrainingCheckoutConsents;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck' || ! function_exists('pcntl_fork')) {
    exit(2);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'pgsql' || DB::scalar('select current_database()') !== 'elcomware_freshcheck' || ! in_array(DB::scalar('select host(inet_server_addr())'), ['127.0.0.1', '::1'], true) || ! str_starts_with((string) DB::scalar('select current_schema()'), 'learntrainrace') || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    exit(3);
}
app(JurisdictionPackSeeder::class)->run();
$owner = User::factory()->create();
$org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic last training seat', 'learntrainrace-'.bin2hex(random_bytes(5)), 'XOF');
$actor = Membership::query()->where('organization_id', $org->id)->sole();
$offer = app(SaveOfferEntry::class)->handle($org, $actor, null, ['service' => 'technology', 'product_category' => 'training', 'price' => 999, 'en' => ['title' => 'Synthetic training'], 'fr' => ['title' => 'Formation test']], 'publish');
$seller = app(LegalEntities::class)->primary($org->id);
if ($seller === null) {
    throw new RuntimeException('Missing synthetic seller.');
}
$draft = app(SavePurchasePolicyDraft::class)->handle($org, $actor, $offer, [
    'mode' => 'fixed_request', 'fulfilment' => 'service', 'seller_id' => $seller->id, 'currency' => 'XOF', 'minor_units' => 0,
    'net' => '1001', 'tax_rate' => '12.5', 'tax_policy' => 'Synthetic reviewed source', 'terms_version' => 'test-1',
    'scope_en' => 'Synthetic scope', 'scope_fr' => 'Périmètre test', 'terms_en' => 'Synthetic terms', 'terms_fr' => 'Conditions test',
    'effective_from' => now()->subDay()->toDateString(), 'effective_to' => now()->addDay()->toDateString(),
], null);
app(PublishPurchasePolicy::class)->handle($org, $actor, $offer, $draft->id);
$parent = null;
$root = null;
foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
    $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
    $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Synthetic notes');
    app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
    $parent = $node->id;
    if ($kind === 'course') {
        $root = $node->id;
    }
}
if ($root === null) {
    exit(4);
}
$release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
$offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root, 'en', 'self_paced', 1, null, null);
app(ConfigurePaidLearningOffering::class)->handle($org, $actor, $offering->id, str_replace('_', '-', $offer->code), 'XOF', 60, 30);
app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
$buyers = [];
foreach ([1, 2] as $index) {
    $buyer = User::factory()->create();
    Auth::guard('web')->setUser($buyer);
    $consents = app(TrainingCheckoutConsents::class);
    $preview = $consents->begin($buyer, $offering->public_key, $buyer->email);
    if ($preview === null || $consents->confirm($buyer, $preview->intentId, $preview->digest) === null) {
        exit(5);
    }
    $buyers[] = ['user' => $buyer->id, 'intent' => $preview->intentId, 'ordinal' => $index];
}
DB::purge();
$start = microtime(true) + 2;
$children = [];
foreach ($buyers as $entry) {
    $pid = pcntl_fork();
    if ($pid === -1) {
        exit(6);
    }
    if ($pid === 0) {
        DB::purge();
        $buyer = User::query()->findOrFail($entry['user']);
        Auth::guard('web')->setUser($buyer);
        while (microtime(true) < $start) {
            usleep(1000);
        }
        try {
            $receipt = app(TrainingOrderAcceptance::class)->accept(Organization::findOrFail($org->id), $buyer, $entry['intent']);
            if ($receipt === null || $receipt->state !== 'held') {
                exit(7);
            }
            echo json_encode(['worker' => $entry['ordinal'], 'result' => 'order and hold']).PHP_EOL;
            exit(0);
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['training'])) {
                exit(8);
            }
            echo json_encode(['worker' => $entry['ordinal'], 'result' => 'capacity denied']).PHP_EOL;
            exit(0);
        }
    }
    $children[] = $pid;
}
foreach ($children as $pid) {
    pcntl_waitpid($pid, $status);
    if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
        exit(9);
    }
}
DB::purge();
$result = [
    'orders' => DB::table('sales_orders')->where('organization_id', $org->id)->where('origin', 'training')->count(),
    'holds' => DB::table('learning_paid_seats')->where('organization_id', $org->id)->where('offering_id', $offering->id)->where('state', 'held')->count(),
    'consumed' => DB::table('learning_checkout_intents')->where('organization_id', $org->id)->whereNotNull('consumed_order_id')->count(),
    'buyer_accounts' => DB::table('sales_commerce_buyers')->where('organization_id', $org->id)->count(),
    'grants' => DB::table('learning_grants')->where('organization_id', $org->id)->count(),
];
echo json_encode($result).PHP_EOL;
exit($result === ['orders' => 1, 'holds' => 1, 'consumed' => 1, 'buyer_accounts' => 1, 'grants' => 0] ? 0 : 10);
