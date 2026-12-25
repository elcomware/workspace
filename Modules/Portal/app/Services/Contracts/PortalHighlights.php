<?php

namespace Modules\Portal\Services\Contracts;

use App\Contracts\Calendar\CalendarWindow;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Delivery\ClientProjects;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\Portal\ClientPortalHighlights;
use App\Contracts\Portal\SharedProject;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Support\ClientSupport;
use App\Models\User;
use App\Support\PublicCatalogue;
use App\Support\PublicCommerce;
use App\Support\PublicOfferRoute;
use Illuminate\Support\Carbon;
use Modules\Portal\Models\PortalAccess;
use Modules\Portal\Services\CommerceBuyerDownloads;
use Modules\Portal\Services\CommerceBuyerOrders;
use Modules\Portal\Services\PortalGrantEligibility;
use Modules\Portal\Services\ProjectBranding;

final readonly class PortalHighlights implements ClientPortalHighlights
{
    public function __construct(private ClientProjects $projects, private PortalGrantEligibility $eligibility, private ProjectBranding $branding, private ClientSupport $support, private ClientLearning $learning, private CommerceBuyerOrders $orders, private CommerceBuyerDownloads $downloads, private PrivateDigitalDeliveryAuthority $delivery) {}

    public function forUser(User $user, array $projects, array $learning, ?string $ordersUrl): array
    {
        $highlight = ['project' => null, 'learning' => null, 'nextSession' => null, 'latestOrder' => null, 'support' => null];
        if (! $user->hasVerifiedEmail()) {
            return $highlight;
        }
        $chosen = collect($projects)->first(fn (SharedProject $p) => $p->pending > 0) ?? collect($projects)->first(fn (SharedProject $p) => $p->stage !== 'Complete') ?? ($projects[0] ?? null);
        if ($chosen !== null) {
            $scope = PortalAccess::query()->where('user_id', $user->id)->where('project_id', (int) $chosen->id)->active()->with('organization')->first();
            $project = $scope === null ? null : $this->projects->find($scope->organization_id, $scope->project_id);
            if ($scope !== null && $project !== null && $chosen->url === '/portal/'.$scope->organization->slug.'/projects/'.$scope->project_id && $this->eligibility->allows($scope, $project)) {
                $images = $this->branding->urls($scope->organization_id, $scope->project_id, fn ($slot) => $chosen->url.'/branding/'.$slot);
                $files = array_map(fn ($file) => $file + ['url' => $file['native'] ? $chosen->url.'/versions/'.$file['id'].'/asset' : $chosen->url.'?view=files'], $this->projects->recentSharedVersions($scope->organization_id, $scope->project_id));
                $highlight['project'] = ['summary' => $chosen, 'coverUrl' => $images['cover'] ?? null, 'files' => $files];
                $ticket = $this->support->latestRequestSummary($scope->organization_id, $scope->project_id, $scope->id);
                if ($ticket !== null) {
                    $highlight['support'] = $ticket + ['url' => $chosen->url.'?view=support&open='.$ticket['id']];
                }
            }
        }
        $highlight['learning'] = collect($learning)->first(fn ($row) => in_array($row['state'], ['active', 'payment_check'], true) && $row['completionRecordId'] === null) ?? collect($learning)->first(fn ($row) => in_array($row['state'], ['active', 'payment_check'], true));
        if ($learning !== []) {
            $zone = in_array($user->timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? $user->timezone : 'UTC';
            $today = now($zone)->toDateString();
            $last = now($zone)->addDays(30)->toDateString();
            $agenda = $this->learning->agenda($user, new CalendarWindow($today, $last), $zone);
            $highlight['nextSession'] = collect($agenda['entries'])->first(fn ($entry) => $entry['kind'] === 'learning' && $entry['status'] === 'scheduled' && $entry['href'] !== null && Carbon::parse($entry['startUtc']) >= now());
        }
        if ($ordersUrl !== null && ($seller = PublicCommerce::seller()) !== null) {
            $order = $this->orders->page($seller, $user, 1)['orders'][0] ?? null;
            if ($order !== null) {
                $language = str_starts_with(app()->getLocale(), 'fr') ? 'fr' : 'en';
                $publicOffer = $order->offerCode === null ? null : PublicOfferRoute::find(app(PublishedOffers::class)->entries($seller->id), $order->offerCode);
                $artwork = $publicOffer === null ? null : PublicCatalogue::present($publicOffer, $language);
                $summary = ['image' => $artwork['image'] ?? null, 'icon' => $artwork['icon'] ?? 'briefcase', 'reference' => $order->reference, 'title' => str_starts_with(app()->getLocale(), 'fr') ? $order->titleFr : $order->titleEn, 'fulfilment' => $order->fulfilment, 'acceptedOn' => $order->acceptedOn, 'url' => $ordersUrl, 'downloadAvailable' => false, 'downloadUrl' => null, 'edition' => null];
                if (in_array($order->fulfilment, ['software', 'template'], true)) {
                    $download = collect($this->downloads->page($seller, $user, 1)['downloads'])->firstWhere('reference', $order->reference);
                    if ($download !== null) {
                        $summary['edition'] = $download['label'];
                        $summary['downloadAvailable'] = config('commerce-delivery.enabled') === true && (app()->environment('testing') || in_array(config('cache.default'), ['redis', 'database'], true)) && $this->delivery->current($seller, $user, (int) $download['id']) !== null;
                        $summary['downloadUrl'] = route('portal.commerce.downloads', ['grant' => $download['id']], false);
                    }
                }
                $highlight['latestOrder'] = $summary;
            }
        }

        return $highlight;
    }
}
