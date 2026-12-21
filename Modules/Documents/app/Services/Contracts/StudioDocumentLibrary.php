<?php

namespace Modules\Documents\Services\Contracts;

use App\Contracts\Documents\DocumentLibrary;
use App\Contracts\Documents\SavedVersion;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Models\DocumentVersion;

final class StudioDocumentLibrary implements DocumentLibrary
{
    public function __construct(private readonly CreateDocument $create) {}

    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int
    {
        $document = $this->create->handle($organization, $author, [
            'template_id' => null,
            'project_id' => null,
            'account_id' => null,
            'kind' => $kind,
            'title' => $title,
            'content' => ['body' => $body],
        ]);

        return (int) DocumentVersion::query()
            ->where('organization_id', $organization->id)
            ->where('document_id', $document->id)
            ->max('id');
    }

    public function hasVersion(int $organizationId, int $versionId): bool
    {
        return DocumentVersion::query()->where('organization_id', $organizationId)->whereKey($versionId)->exists();
    }

    public function versions(int $organizationId, array $versionIds): array
    {
        $ids = array_values(array_filter($versionIds, static fn (?int $id): bool => $id !== null));
        if ($ids === []) {
            return [];
        }
        $rows = [];
        foreach ($this->query($organizationId)->whereKey($ids)->get() as $version) {
            $rows[$version->id] = $this->summary($version);
        }

        return $rows;
    }

    public function recentVersions(int $organizationId, int $limit = 50): array
    {
        $rows = [];
        foreach ($this->query($organizationId)->orderByDesc('id')->limit($limit)->get() as $version) {
            $rows[] = $this->summary($version);
        }

        return $rows;
    }

    /** @return Builder<DocumentVersion> */
    private function query(int $organizationId): Builder
    {
        return DocumentVersion::query()->where('organization_id', $organizationId)->with('document');
    }

    private function summary(DocumentVersion $version): SavedVersion
    {
        return new SavedVersion(
            $version->id,
            $version->document_id,
            $version->document->title,
            $version->document->kind,
            $version->revision,
            $version->document->status,
        );
    }
}
