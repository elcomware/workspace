<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\GeneratedOutputAccess;
use App\Contracts\Commerce\GenerationDispatch;
use App\Contracts\Commerce\GenerationGrantAccess;
use App\Contracts\Commerce\GenerationGrantWitness;
use App\Contracts\Commerce\GenerationInputPreparation;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Portal\Services\Commerce\BuyerGenerationCapability;
use Modules\Portal\Services\Commerce\ReserveGeneration;
use Modules\Portal\Services\CommerceBuyerGenerations;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class CommerceGenerationsController
{
    private const array PRIVATE_HEADERS = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex',
        'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];

    private const string REVIEW = 'commerce.generation.review';

    public function __construct(private readonly CommerceBuyerGenerations $generations, private readonly GenerationGrantAccess $grants,
        private readonly GenerationInputPreparation $inputs, private readonly ReserveGeneration $reservations,
        private readonly GenerationDispatch $dispatch, private readonly GeneratedOutputAccess $outputs, private readonly AuditTrail $audit) {}

    public function index(Request $request): Response
    {
        $scope = $this->buyer($request);
        if ($scope === null) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        [$seller, $buyer] = $scope;
        $page = max(1, min(1000, $request->integer('page', 1)));
        $records = $this->generations->page($seller, $buyer, $page);
        $selected = $request->integer('grant', 0);
        $detail = null;
        foreach ($records['generations'] as $record) {
            if ($record['id'] !== $selected) {
                continue;
            }
            $review = null;
            $form = null;
            if ($record['phase'] === 'not_submitted' && $this->formEnabled()) {
                $witness = $this->grants->current($seller, $buyer, $selected);
                if ($witness !== null) {
                    $form = BuyerGenerationCapability::formForWitness($witness);
                    $review = $form === null ? null : $this->review($request, $witness, $form);
                }
            }
            $resultUrl = $record['resultRetained'] && $record['resultKind'] !== null && config('commerce-generation-results.enabled') === true
                ? route('portal.commerce.generations.result', ['grantId' => $selected], false) : null;
            $detail = [...$record, 'reviewHandle' => $review, 'formKind' => $form,
                'submitUrl' => $review === null ? null : route('portal.commerce.generations.submit', ['grantId' => $selected], false),
                'resultUrl' => $resultUrl, 'csrf' => $resultUrl === null ? null : $request->session()->token()];
            break;
        }
        $response = Inertia::render('portal/commerce-generations', ['generations' => $records['generations'], 'page' => $page,
            'hasMore' => $records['hasMore'], 'selected' => $detail])->toResponse($request);
        $response->headers->add(self::PRIVATE_HEADERS);

        return $response;
    }

    public function submit(Request $request, int $grantId): JsonResponse
    {
        $scope = $this->buyer($request);
        if ($scope === null || ! $this->formEnabled() || $grantId < 1) {
            return $this->unavailable();
        }
        [$seller, $buyer] = $scope;
        $review = $request->session()->get(self::REVIEW);
        $handle = $request->input('review');
        $fields = $request->input('fields');
        if (! is_array($review) || ! is_string($handle) || ! is_string($review['handle'] ?? null) || ! hash_equals($review['handle'], $handle)
            || ($review['seller'] ?? null) !== $seller->id || ($review['buyer'] ?? null) !== $buyer->id || ($review['grant'] ?? null) !== $grantId
            || ! is_int($review['expires'] ?? null) || $review['expires'] <= now()->timestamp
            || ! is_string($review['request'] ?? null) || ! is_string($review['payload'] ?? null) || ! is_array($fields)) {
            return $this->unavailable();
        }
        $invalidInput = false;
        try {
            $reservation = DB::transaction(function () use ($seller, $buyer, $grantId, $review, $fields, &$invalidInput) {
                $witness = $this->grants->current($seller, $buyer, $grantId);
                if ($witness === null || BuyerGenerationCapability::formForWitness($witness) === null
                    || BuyerGenerationCapability::formForWitness($witness) !== ($review['form'] ?? null) || ($review['order'] ?? null) !== $witness->orderId
                    || $this->generations->hasReservation($seller, $grantId)) {
                    throw ValidationException::withMessages(['generation' => __('Generation access is unavailable.')]);
                }
                $payload = $this->inputs->prepare($seller, $buyer, $witness->orderId, $review['payload'], $fields);
                if ($payload === null) {
                    $invalidInput = true;
                    throw ValidationException::withMessages(['generation' => __('Check the document details and try again.')]);
                }
                $result = $this->reservations->reserve($seller, $buyer, $witness->orderId, $review['request'], $review['payload']);
                if ($result === null || $result->grantId !== $grantId) {
                    throw ValidationException::withMessages(['generation' => __('Generation access is unavailable.')]);
                }

                return $result;
            });
        } catch (ValidationException) {
            // Never redirect with old input, payload values or a private witness.
            return response()->json(['message' => $invalidInput ? __('Check the document details and try again.') : __('Generation access is unavailable.')], 422, self::PRIVATE_HEADERS);
        }
        // The durable reservation already exists; queue admission has its own fresh authority.
        // A false request leaves the honest reserved state, not a completed result.
        $request->session()->forget(self::REVIEW);
        try {
            $queued = $this->dispatch->request($seller, $buyer, $reservation->id);
        } catch (Throwable) {
            // Durable reservation remains; do not leak adapter error details or create another one.
            $queued = false;
        }
        if (! $queued) {
            $this->audit->record($seller, null, 'commerce.generation.dispatch_not_queued', 'commerce_entitlement_grant', $grantId);
        }

        return response()->json(['next' => route('portal.commerce.generations', ['grant' => $grantId], false)], 200, self::PRIVATE_HEADERS);
    }

    public function result(Request $request, int $grantId): Response
    {
        $scope = $this->buyer($request);
        if ($scope === null || $grantId < 1 || $request->headers->has('Range') || config('commerce-generation-results.enabled') !== true) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        [$seller, $buyer] = $scope;
        $result = $this->generations->result($seller, $buyer, $grantId);
        $output = $result === null ? null : $this->outputs->current($seller, $buyer, $result['id']);
        if ($result === null || $output === null || $output->grantId !== $grantId || $output->format !== 'html' || $output->byteCount < 1 || $output->byteCount > 8192
            || strlen($output->bytes) !== $output->byteCount || ! hash_equals($output->sha256, hash('sha256', $output->bytes))) {
            return response('', 404, self::PRIVATE_HEADERS);
        }
        $this->audit->record($seller, null, 'commerce.generation.result_authorized', 'commerce_entitlement_grant', $grantId);

        // A bounded already verified HTML file is returned as an attachment only, never rendered inline.
        return response($output->bytes, 200, [...self::PRIVATE_HEADERS, 'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$result['filename'].'"', 'Content-Length' => (string) $output->byteCount]);
    }

    private function formEnabled(): bool
    {
        return config('session.driver') !== 'cookie' && $this->dispatch->available();
    }

    private function review(Request $request, GenerationGrantWitness $witness, string $form): string
    {
        $current = $request->session()->get(self::REVIEW);
        if (is_array($current) && ($current['seller'] ?? null) === $witness->organizationId && ($current['buyer'] ?? null) === $witness->buyerUserId
            && ($current['grant'] ?? null) === $witness->grantId && ($current['form'] ?? null) === $form && is_int($current['expires'] ?? null) && $current['expires'] > now()->timestamp
            && is_string($current['handle'] ?? null)) {
            return $current['handle'];
        }
        $handle = Str::random(48);
        $request->session()->put(self::REVIEW, ['handle' => $handle, 'seller' => $witness->organizationId, 'buyer' => $witness->buyerUserId,
            'grant' => $witness->grantId, 'order' => $witness->orderId, 'form' => $form, 'request' => (string) Str::uuid(), 'payload' => (string) Str::uuid(),
            'expires' => now()->addMinutes(15)->timestamp]);

        return $handle;
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => __('Generation access is unavailable.')], 422, self::PRIVATE_HEADERS);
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
