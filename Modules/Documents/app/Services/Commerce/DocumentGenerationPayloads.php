<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Commerce\GenerationExecutionAuthority;
use App\Contracts\Commerce\GenerationExecutionWitness;
use App\Contracts\Commerce\GenerationInputPreparation;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Contracts\Commerce\ValidatedGenerationPayload;
use App\Contracts\Sales\AcceptedDigitalOrders;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter as PayloadEncryption;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use JsonException;
use LogicException;
use Modules\Documents\Models\DocumentSignaturePayload;

/** Internal preparation and digest-only witness. Never dispatches, renders, grants or returns raw fields. */
final class DocumentGenerationPayloads implements GenerationInputPreparation, GenerationPayloadAuthority
{
    private const MAX_PREPARATIONS = 5;

    public function __construct(private readonly DocumentGenerationOrderScope $scope, private readonly DocumentGenerationRegistry $registry, private readonly PayloadEncryption $encryption, private readonly GenerationExecutionAuthority $executions, private readonly AcceptedDigitalOrders $orders) {}

    /** @param array<string,mixed> $input */
    public function prepare(Organization $organization, User $buyer, int $orderId, string $payloadId, #[\SensitiveParameter] array $input): ?ValidatedGenerationPayload
    {
        if (Auth::guard('web')->id() !== $buyer->id || ! self::uuid($payloadId) || ! Schema::hasTable('document_signature_payloads')) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $orderId, $payloadId, $input): ?ValidatedGenerationPayload {
            $accepted = $this->scope->lock($organization, $buyer, $orderId);
            $template = self::template($accepted);
            $review = $template === null ? null : $this->registry->reviewed($organization->id, $template);
            $fields = $template?->parse($input);
            if ($accepted === null || $template === null || $review === null || $fields === null) {
                return null;
            }
            $digest = self::digest($accepted, $template, $payloadId, $review['review_reference'], $fields);
            if ($digest === null) {
                return null;
            }
            $existing = DocumentSignaturePayload::query()->where('organization_id', $organization->id)->where('payload_id', $payloadId)->lockForUpdate()->first();
            if ($existing !== null) {
                $witness = $this->witness($existing, $accepted, $template, $review['review_reference']);

                return $witness !== null && hash_equals($witness->digest, $digest) ? $witness : null;
            }
            if (DocumentSignaturePayload::query()->where('organization_id', $organization->id)->where('order_id', $orderId)
                ->where('line_id', $accepted->order->lineId)->limit(self::MAX_PREPARATIONS)->count() >= self::MAX_PREPARATIONS) {
                return null;
            }
            $now = now();
            $row = DocumentSignaturePayload::query()->create(['organization_id' => $organization->id, 'order_id' => $orderId,
                'line_id' => $accepted->order->lineId, 'buyer_user_id' => $buyer->id, 'payload_id' => $payloadId,
                'template_version' => $template->version(), 'review_reference' => $review['review_reference'],
                'payload_digest' => $digest, 'snapshot_digest' => $accepted->snapshotDigest, 'private_fields' => $fields->facts(),
                'prepared_at' => $now, 'expires_at' => $now->copy()->addMinutes($review['retention_minutes'])]);

            return $this->witness($row, $accepted, $template, $review['review_reference']);
        });
    }

    public function lock(int $organizationId, int $buyerUserId, int $orderId, int $lineId, string $payloadId): ?ValidatedGenerationPayload
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Document generation payload requires caller transaction.');
        }
        if (Auth::guard('web')->id() !== $buyerUserId || ! self::uuid($payloadId) || ! Schema::hasTable('document_signature_payloads')) {
            return null;
        }
        $organization = Organization::query()->find($organizationId);
        $buyer = User::query()->find($buyerUserId);
        if ($organization === null || $buyer === null) {
            return null;
        }
        $accepted = $this->scope->lock($organization, $buyer, $orderId);
        $template = self::template($accepted);
        $review = $template === null ? null : $this->registry->reviewed($organizationId, $template);
        if ($accepted === null || $template === null || $review === null || $accepted->order->lineId !== $lineId) {
            return null;
        }
        $row = DocumentSignaturePayload::query()->where('organization_id', $organizationId)->where('buyer_user_id', $buyerUserId)
            ->where('order_id', $orderId)->where('line_id', $lineId)->where('payload_id', $payloadId)->lockForUpdate()->first();

        return $row === null ? null : $this->witness($row, $accepted, $template, $review['review_reference']);
    }

    /** Internal Documents-only current server execution read, never callable from an HTTP route.
     * @return array{template:DocumentGenerationTemplate,fields:GenerationFields,witness:GenerationExecutionWitness}|null
     */
    public function fieldsForRunningExecution(int $organizationId, int $reservationId, string $executionId): ?array
    {
        $execution = $this->executions->lock($organizationId, $reservationId, $executionId);
        $template = $execution === null ? null : DocumentGenerationTemplate::exact($execution->capabilityKey, $execution->capabilityVersion);
        if ($execution === null || $template === null
            || $execution->format !== 'html' || ! Schema::hasTable('document_signature_payloads')) {
            return null;
        }
        $accepted = $this->orders->find($organizationId, $execution->orderId);
        $review = $this->registry->reviewed($organizationId, $template);
        if ($accepted === null || $review === null || $accepted->buyerUserId !== $execution->buyerUserId
            || $accepted->order->organizationId !== $organizationId || $accepted->order->orderId !== $execution->orderId || $accepted->order->lineId !== $execution->lineId
            || ! hash_equals($accepted->snapshotDigest, $execution->snapshotDigest) || $accepted->outputFormat !== $execution->format
            || $accepted->capability?->key !== $execution->capabilityKey || $accepted->capability->version !== $execution->capabilityVersion) {
            return null;
        }
        $row = DocumentSignaturePayload::query()->where('organization_id', $organizationId)->where('buyer_user_id', $execution->buyerUserId)
            ->where('order_id', $execution->orderId)->where('line_id', $execution->lineId)->where('payload_id', $execution->payloadId)->lockForUpdate()->first();
        if ($row === null || ! hash_equals($row->payload_digest, $execution->payloadDigest)) {
            return null;
        }
        $fields = $this->validatedFields($row, $accepted, $template, $review['review_reference']);

        return $fields === null ? null : ['template' => $template, 'fields' => $fields, 'witness' => $execution];
    }

    private function witness(DocumentSignaturePayload $row, AcceptedDigitalOrderSnapshot $accepted, DocumentGenerationTemplate $template, string $reviewReference): ?ValidatedGenerationPayload
    {
        if ($this->validatedFields($row, $accepted, $template, $reviewReference) === null) {
            return null;
        }

        return new ValidatedGenerationPayload($row->organization_id, $accepted->buyerUserId, $row->order_id, $row->line_id, $row->payload_id,
            $template->value, $template->version(), 'html', $row->payload_digest);
    }

    private function validatedFields(DocumentSignaturePayload $row, AcceptedDigitalOrderSnapshot $accepted, DocumentGenerationTemplate $template, string $reviewReference): ?GenerationFields
    {
        $order = $accepted->order;
        if ($row->organization_id !== $order->organizationId || $row->order_id !== $order->orderId || $row->line_id !== $order->lineId
            || $row->buyer_user_id !== $accepted->buyerUserId || $row->template_version !== $template->version()
            || $row->review_reference !== $reviewReference || ! hash_equals($row->snapshot_digest, $accepted->snapshotDigest)
            || $row->purged_at !== null || $row->prepared_at->gt(now()) || $row->expires_at->lte(now())) {
            return null;
        }
        $encrypted = $row->getRawOriginal('private_fields');
        if (! is_string($encrypted) || $encrypted === '') {
            return null;
        }
        try {
            $json = $this->encryption->decrypt($encrypted, false);
            $raw = is_string($json) ? json_decode($json, true, 16, JSON_THROW_ON_ERROR) : null;
        } catch (DecryptException|JsonException) {
            return null;
        }
        $fields = is_array($raw) ? $template->parse($raw) : null;
        $digest = $fields === null ? null : self::digest($accepted, $template, $row->payload_id, $reviewReference, $fields);
        if ($digest === null || ! hash_equals($row->payload_digest, $digest)) {
            return null;
        }

        return $fields;
    }

    private static function digest(AcceptedDigitalOrderSnapshot $accepted, DocumentGenerationTemplate $template, string $payloadId, string $reviewReference, #[\SensitiveParameter] GenerationFields $fields): ?string
    {
        $key = config('app.key');
        $cipher = config('app.cipher');
        if (! is_string($key) || ! is_string($cipher)) {
            return null;
        }
        $key = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($key) || ! Encrypter::supported($key, $cipher)) {
            return null;
        }
        $domainKey = hash_hmac('sha256', $template->digestDomain(), $key, true);
        $order = $accepted->order;

        return hash_hmac('sha256', json_encode([$order->organizationId, $accepted->buyerUserId, $order->orderId, $order->lineId, $accepted->snapshotDigest,
            $payloadId, $template->value, $template->version(), 'html', $template->fingerprint(), $reviewReference, $fields->facts()], JSON_THROW_ON_ERROR), $domainKey);
    }

    private static function template(?AcceptedDigitalOrderSnapshot $accepted): ?DocumentGenerationTemplate
    {
        return $accepted?->capability === null ? null : DocumentGenerationTemplate::exact($accepted->capability->key, $accepted->capability->version);
    }

    private static function uuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value) === 1;
    }
}
