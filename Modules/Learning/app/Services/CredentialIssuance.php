<?php

namespace Modules\Learning\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningCredential;

final readonly class CredentialIssuance
{
    public function __construct(private CurriculumAuthority $authority, private CertificateDesigns $designs) {}

    /** @param array<string,mixed> $evidence */
    public function create(Organization $organization, Membership $actor, LearningCompletionRecord $record, array $evidence, int $revision): LearningCredential
    {
        $locale = explode('-', strtolower($record->locale))[0];
        if (! in_array($locale, ['en', 'fr'], true)) {
            $this->authority->invalid('credential', 'This certificate template supports English and French.');
        }
        $brand = $organization->slug === config('learning.brand_organization') ? ['name' => config('learning.brand_name'), 'tagline' => config($locale === 'fr' ? 'learning.brand_tagline_fr' : 'learning.brand_tagline_en')] : null;
        $reference = (string) Str::ulid();
        $base = rtrim((string) (config('learning.verification_base_url') ?: config('app.url')), '/');
        if (! filter_var($base, FILTER_VALIDATE_URL) || ! in_array(parse_url($base, PHP_URL_SCHEME), ['https', 'http'], true) || parse_url($base, PHP_URL_QUERY) !== null || parse_url($base, PHP_URL_FRAGMENT) !== null || parse_url($base, PHP_URL_USER) !== null) {
            $this->authority->invalid('credential', 'Set a valid public verification address.');
        }

        $design = $this->designs->latest($organization);
        $snapshot = ['brand' => $brand, 'issuer' => $record->issuer_name, 'learner' => $record->learner_name, 'course' => $record->course_title, 'locale' => $record->locale, 'rule' => $evidence['rule'], 'evidence' => $evidence, 'verification_url' => $base.'/'.$locale.'/verify/certificate/'.$reference];
        if ($design !== null) {
            $snapshot['design'] = $this->designs->describe($design);
        }

        return LearningCredential::query()->create(['organization_id' => $organization->id, 'completion_record_id' => $record->id, 'issued_by' => $actor->id, 'revision' => $revision, 'reference' => $reference, 'template' => $design === null ? 'elcomware-landscape-v2' : 'elcomware-landscape-v3', 'state' => 'pending', 'snapshot' => $snapshot, 'issued_at' => now()]);
    }
}
