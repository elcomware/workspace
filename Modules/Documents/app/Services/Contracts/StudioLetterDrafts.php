<?php

namespace Modules\Documents\Services\Contracts;

use App\Contracts\Documents\LetterDrafts;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Models\DocumentVersion;

final class StudioLetterDrafts implements LetterDrafts
{
    public function __construct(private readonly CreateDocument $createDocument) {}

    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int
    {
        $document = $this->createDocument->handle($organization, $author, [
            'template_id' => null,
            'project_id' => null,
            'account_id' => null,
            'kind' => $kind,
            'title' => $title,
            'content' => ['body' => $body],
        ]);

        return DocumentVersion::query()
            ->where('organization_id', $organization->id)
            ->where('document_id', $document->id)
            ->orderByDesc('revision')
            ->firstOrFail()
            ->id;
    }
}
