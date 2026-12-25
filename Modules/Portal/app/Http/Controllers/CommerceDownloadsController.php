<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\PrivateDigitalDeliveryAuthority;
use App\Contracts\Commerce\PrivateDigitalDownloads;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Modules\Portal\Services\CommerceBuyerDownloads;
use Symfony\Component\HttpFoundation\Response;

final class CommerceDownloadsController
{
    private const array PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
        'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    public function __construct(private readonly CommerceBuyerDownloads $downloads, private readonly PrivateDigitalDeliveryAuthority $authority,
        private readonly PrivateDigitalDownloads $preparation, private readonly AuditTrail $audit) {}

    public function index(Request $request): Response
    {
        $scope = $this->buyer($request);
        if ($scope === null) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        [$seller, $buyer] = $scope;
        $page = max(1, min(1000, $request->integer('page', 1)));
        $result = $this->downloads->page($seller, $buyer, $page);
        $selected = $request->integer('grant', 0);
        $detail = null;
        foreach ($result['downloads'] as $record) {
            if ($record['id'] === $selected) {
                $available = $this->enabled() && $this->authority->current($seller, $buyer, $selected) !== null;
                $detail = [...$record, 'available' => $available,
                    'downloadUrl' => $available ? route('portal.commerce.downloads.download', ['grantId' => $selected], false) : null,
                    'csrf' => $available ? $request->session()->token() : null];
                break;
            }
        }
        $response = Inertia::render('portal/commerce-downloads', ['downloads' => $result['downloads'], 'page' => $page,
            'hasMore' => $result['hasMore'], 'selected' => $detail])->toResponse($request);
        $response->headers->add(self::PRIVATE_HEADERS);

        return $response;
    }

    public function download(Request $request, int $grantId): Response
    {
        $scope = $this->buyer($request);
        if (! $this->enabled() || $scope === null || $grantId < 1 || $request->headers->has('Range')) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        [$seller, $buyer] = $scope;
        $before = $this->authority->current($seller, $buyer, $grantId);
        if ($before === null) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        // One bounded private spool at a time across the shared cache. A deployment must
        // keep request/worker deadlines below the lease; no process-local cache in production.
        $lease = Cache::lock('commerce-private-download-preparation', 900);
        if (! $lease->get()) {
            return response('', 429, [...self::PRIVATE_HEADERS, 'Retry-After' => '30']);
        }
        $prepared = null;
        $streaming = false;
        try {
            $prepared = $this->preparation->prepare($seller, $buyer, $grantId);
            if ($prepared === null) {
                return response('', 404, self::PRIVATE_HEADERS);
            }
            $after = $this->authority->current($seller, $buyer, $grantId);
            if ($after === null || ! $before->matches($after) || $prepared->bytes !== $after->release->bytes) {
                return response('', 404, self::PRIVATE_HEADERS);
            }
            $this->audit->record($seller, null, 'commerce.download.authorized', 'commerce_entitlement_grant', $grantId);
            $response = response()->streamDownload(function () use ($prepared, $lease, $seller, $buyer, $grantId, $after): void {
                try {
                    // Do not emit bytes if access changed between response creation and streaming.
                    $current = $this->authority->current($seller, $buyer, $grantId);
                    if ($current === null || ! $after->matches($current)) {
                        return;
                    }
                    $output = fopen('php://output', 'wb');
                    if ($output !== false) {
                        try {
                            $prepared->copyTo($output);
                        } finally {
                            fclose($output);
                        }
                    }
                } finally {
                    $prepared->close();
                    $lease->release();
                }
            }, $prepared->filename, [...self::PRIVATE_HEADERS, 'Content-Type' => $prepared->mediaType, 'Content-Length' => (string) $prepared->bytes]);
            $streaming = true;

            return $response;
        } finally {
            if (! $streaming) {
                $prepared?->close();
                $lease->release();
            }
        }
    }

    private function enabled(): bool
    {
        return config('commerce-delivery.enabled') === true
            && (app()->environment('testing') || in_array(config('cache.default'), ['redis', 'database'], true));
    }

    /** @return array{Organization,User}|null */
    private function buyer(Request $request): ?array
    {
        $seller = PublicCommerce::seller();
        $buyer = $request->user();
        if ($seller === null || ! $buyer instanceof User || ! $buyer->hasVerifiedEmail() || Membership::query()
            ->where('organization_id', $seller->id)->where('user_id', $buyer->id)->exists()) {
            return null;
        }

        return [$seller, $buyer];
    }
}
