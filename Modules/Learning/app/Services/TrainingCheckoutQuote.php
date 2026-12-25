<?php

namespace Modules\Learning\Services;

use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Learning\VerifiedTrainingCheckoutConsent;
use Illuminate\Support\Carbon;
use Modules\Learning\Models\LearningOffering;
use stdClass;

final readonly class TrainingCheckoutQuote
{
    public function __construct(public LearningOffering $offering, public stdClass $policy, public PurchaseSnapshot $purchase) {}

    public function digest(#[\SensitiveParameter] string $buyer, #[\SensitiveParameter] string $participant): string
    {
        return hash('sha256', json_encode([
            'version' => 'training-consent-v1', 'organization' => $this->offering->organization_id,
            'offering' => $this->offering->id, 'release' => $this->offering->release_id, 'course' => $this->offering->course_node_id,
            'mode' => $this->offering->mode, 'locale' => $this->offering->locale,
            'starts' => $this->offering->starts_at?->toIso8601String(), 'ends' => $this->offering->ends_at?->toIso8601String(),
            'capacity' => $this->offering->capacity, 'paid_policy' => (int) $this->policy->id,
            'hold_minutes' => (int) $this->policy->hold_minutes, 'access_days' => (int) $this->policy->access_days,
            'purchase' => $this->purchase, 'buyer' => $buyer, 'participant' => $participant,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function consent(stdClass $row): VerifiedTrainingCheckoutConsent
    {
        return new VerifiedTrainingCheckoutConsent(
            $row->id, $this->offering->organization_id, (int) $row->buyer_user_id, $this->offering->id, $this->offering->release_id, $this->offering->course_node_id, (int) $this->policy->id,
            $row->buyer_fingerprint, $row->participant_fingerprint, $this->purchase, $row->digest,
            $row->accepted_at === null ? null : Carbon::parse($row->accepted_at)->toIso8601String(), Carbon::parse($row->expires_at)->toIso8601String(),
        );
    }
}
