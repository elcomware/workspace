<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Models\Template;

final class CreateDocument
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ProjectPortfolio $projects,
        private readonly ClientAccounts $accounts,
        private readonly ReferenceNumbers $numbers,
    ) {}

    /**
     * @param  array{
     *     template_id: int|null,
     *     project_id: int|null,
     *     account_id: int|null,
     *     kind: string,
     *     title: string,
     *     content: array<string, mixed>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Document
    {
        if ($data['template_id'] !== null && ! Template::query()->where('organization_id', $organization->id)->whereKey($data['template_id'])->exists()) {
            throw ValidationException::withMessages(['template_id' => 'Selected template does not belong to this organisation.']);
        }
        if ($data['project_id'] !== null && ! $this->projectExists($organization->id, $data['project_id'])) {
            throw ValidationException::withMessages(['project_id' => 'Selected project does not belong to this organisation.']);
        }
        if ($data['account_id'] !== null && ! $this->accounts->exists($organization->id, $data['account_id'])) {
            throw ValidationException::withMessages(['account_id' => 'Selected account does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data): Document {
            $document = new Document([
                'organization_id' => $organization->id,
                'template_id' => $data['template_id'],
                'project_id' => $data['project_id'],
                'account_id' => $data['account_id'],
                'owner_id' => $actor->id,
                'kind' => trim($data['kind']),
                'title' => trim($data['title']),
                'status' => 'draft',
            ]);
            // The record reference is server-owned and independent of correspondence text.
            $document->internal_reference = $this->numbers->next($organization->id, 'document', now()->toDateString());
            $document->save();

            DocumentVersion::create([
                'organization_id' => $organization->id,
                'document_id' => $document->id,
                'revision' => 1,
                'editor_id' => $actor->id,
                'content' => $data['content'],
                'output_id' => null,
                'approval_id' => null,
            ]);

            $this->audit->record($organization, $actor, 'documents.document.created', 'document', $document->id, [
                'title' => $document->title,
                'kind' => $document->kind,
                'internal_reference' => $document->internal_reference,
            ]);

            return $document;
        });
    }

    private function projectExists(int $organizationId, int $projectId): bool
    {
        foreach ($this->projects->projects($organizationId) as $project) {
            if ($project->id === $projectId) {
                return true;
            }
        }

        return false;
    }
}
