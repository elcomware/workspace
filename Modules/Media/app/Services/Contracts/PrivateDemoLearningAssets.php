<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\DemoLearningAssets;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Support\Seeding\DemoData;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\LibraryIngest;

final readonly class PrivateDemoLearningAssets implements DemoLearningAssets
{
    public function __construct(private MediaSpaces $spaces, private LibraryIngest $ingest) {}

    public function prepare(Organization $organization, Membership $actor): array
    {
        DemoData::assertAllowed();
        if ($organization->slug !== 'elcomware-studio' || $actor->organization_id !== $organization->id || $actor->status !== 'active' || $actor->user->email !== 'test@example.com') {
            return [];
        }

        $this->spaces->syncOrganizationSpaces($organization->id, $actor->id);
        $library = MediaLibrary::query()->where('organization_id', $organization->id)->where('code', 'learning')->where('visibility', 'private')->first();
        if ($library === null) {
            return [];
        }

        $media = [];
        foreach (['leadership.webp', 'digital.webp', 'climate.webp', 'source-review.webm'] as $file) {
            $bytes = file_get_contents(__DIR__.'/../../../database/seeders/assets/learning/'.$file);
            if ($bytes === false) {
                throw new \RuntimeException('Learning demo asset missing.');
            }
            $result = $this->ingest->file($organization, $library, 'Course resources', $actor, 'Learning demo '.$file, $file, $bytes, 'Original synthetic teaching asset');
            $media[$file] = $result['item']->id;
        }

        return $media;
    }
}
