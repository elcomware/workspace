<?php

namespace Modules\Learning\Services;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningCertificateDesign;
use Modules\Learning\Models\LearningCredential;

final readonly class CertificateDesigns
{
    public const PALETTES = ['classic', 'teal', 'navy', 'plum'];

    public function __construct(private CurriculumAuthority $authority, private AuditTrail $audit, private CertificatePdf $renderer) {}

    public function latest(Organization $organization): ?LearningCertificateDesign
    {
        return LearningCertificateDesign::query()->where('organization_id', $organization->id)->orderByDesc('version')->first();
    }

    /** @return array{id:int|null,version:int,label:string,palette:string,publishedAt:?string} */
    public function describe(?LearningCertificateDesign $design): array
    {
        return $design === null
            ? ['id' => null, 'version' => 0, 'label' => __('Classic certificate'), 'palette' => 'classic', 'publishedAt' => null]
            : ['id' => $design->id, 'version' => $design->version, 'label' => $design->label, 'palette' => $design->palette, 'publishedAt' => $design->published_at->toIso8601String()];
    }

    /** @return array<string,mixed> */
    public function studio(Organization $organization, int $page): array
    {
        $list = LearningCertificateDesign::query()->where('organization_id', $organization->id)->orderByDesc('version')->paginate(12, ['*'], 'page', $page);

        return ['current' => $this->describe($this->latest($organization)), 'rows' => array_map(fn ($row) => $this->describe($row), $list->items()), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage(), 'palettes' => self::PALETTES];
    }

    public function publish(Organization $organization, Membership $actor, string $label, string $palette, int $expectedVersion): LearningCertificateDesign
    {
        return DB::transaction(function () use ($organization, $actor, $label, $palette, $expectedVersion): LearningCertificateDesign {
            $actor = $this->authority->lock($organization, $actor);
            $current = $this->latest($organization);
            $label = trim($label);
            if ($label === '' || mb_strlen($label) > 100 || ! in_array($palette, self::PALETTES, true) || ($current === null ? 0 : $current->version) !== $expectedVersion) {
                $this->authority->invalid('design', 'Review the current certificate design before publishing a new version.');
            }
            $design = LearningCertificateDesign::query()->create(['organization_id' => $organization->id, 'version' => $expectedVersion + 1, 'label' => $label, 'palette' => $palette, 'published_by' => $actor->id, 'published_at' => now()]);
            $this->audit->record($organization, $actor, 'learning.certificate_design_published', 'learning_certificate_design', $design->id, ['version' => $design->version, 'palette' => $palette]);

            return $design;
        });
    }

    /** Actual renderer, non-issued example with no reference/verification URL. */
    public function preview(Organization $organization, string $palette, string $locale): ?string
    {
        if (! in_array($palette, self::PALETTES, true) || ! in_array($locale, ['en', 'fr'], true)) {
            return null;
        }
        $brand = $organization->slug === config('learning.brand_organization') ? ['name' => config('learning.brand_name'), 'tagline' => config($locale === 'fr' ? 'learning.brand_tagline_fr' : 'learning.brand_tagline_en')] : null;
        $sample = new LearningCredential(['reference' => 'PREVIEW', 'template' => $palette === 'classic' ? 'elcomware-landscape-v2' : 'elcomware-landscape-v3', 'issued_at' => now(),
            'snapshot' => ['brand' => $brand, 'issuer' => $organization->name, 'learner' => trans('Example learner', [], $locale), 'course' => trans('Example course', [], $locale), 'locale' => $locale, 'rule' => 'completion', 'design' => ['palette' => $palette], 'design_preview' => true]]);

        return $this->renderer->preview($this->renderer->render($sample));
    }
}
