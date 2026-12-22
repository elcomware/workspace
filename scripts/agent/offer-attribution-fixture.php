<?php

use App\Contracts\Sales\PageEnquiryAttribution;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Models\ServiceGroup;
use Modules\Sales\Models\Enquiry;

if ($argc !== 4) {
    exit(2);
}
[$script, $repo, $mode, $run] = $argv;
if (! preg_match('/^[a-f0-9]{12}$/D', $run) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
    exit(3);
}
chdir($repo);
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (! app()->environment('testing') || config('database.default') !== 'pgsql' || ($c['database'] ?? null) !== 'elcomware_freshcheck' || ! in_array($c['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true) || ! empty($c['url']) || config('mail.default') !== 'array' || config('queue.default') !== 'sync' || DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck') {
    exit(4);
}
$org = Organization::where('slug', 'elcomware-studio')->sole();
$user = User::where('email', 'test@example.com')->sole();
$actor = $org->memberships()->where('user_id', $user->id)->sole();
$alias = 'source-qa-'.$run;
$code = str_replace('-', '_', $alias);
$copy = ['service' => 'technology', 'price' => 0, 'en' => ['title' => 'Source QA '.$run, 'summary' => 'Synthetic QA scope'], 'fr' => ['title' => 'Source QA '.$run, 'summary' => 'Périmètre synthétique']];
if ($mode === 'seed') {
    if (Offer::where('organization_id', $org->id)->where('code', $code)->exists()) {
        exit(5);
    }
    $group = ServiceGroup::where('organization_id', $org->id)->where('code', 'technology')->firstOrFail();
    $draft = app(CreateOffer::class)->handle($org, $actor, ['group_id' => $group->id, 'code' => $code, 'name' => 'Source QA '.$run, 'description' => 'Synthetic QA', 'before_sale' => '', 'after_sale' => '', 'delivery_kind' => 'service']);
    $offer = app(SaveOfferEntry::class)->handle($org, $actor, $draft, $copy, 'publish');
    if ($offer->code !== $code) {
        exit(5);
    }
    echo $alias;
    exit;
}
$offer = Offer::where('organization_id', $org->id)->where('code', $code)->sole();
if ($mode === 'retire') {
    app(SaveOfferEntry::class)->handle($org, $actor, $offer, $copy, 'hide');
    echo 'retired';
} elseif ($mode === 'verify') {
    $rows = [];
    foreach (['en', 'fr', 'retired'] as $language) {
        $record = Enquiry::where('organization_id', $org->id)->where('email', 'qa-'.$run.'-'.$language.'@example.org')->sole();
        $rows[$language] = ['source' => $record->attribution['source_page'] ?? null, 'source_language' => $record->attribution['source_language'] ?? null, 'offer' => $record->attribution['source_offer_id'] ?? null, 'selected' => $record->brief['offers'] ?? [], 'needs_preserved' => $record->needs === 'Synthetic browser enquiry '.$run];
    }
    $page = collect(app(PageEnquiryAttribution::class)->contactSources($org->id))->firstWhere('page', 'offers/'.$alias);
    echo json_encode(['offer' => $offer->id, 'rows' => $rows, 'source_result' => $page], JSON_THROW_ON_ERROR);
} else {
    exit(6);
}
