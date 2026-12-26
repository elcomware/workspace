<?php

namespace Modules\Documents\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Documents\Models\BrandProfile;
use Modules\Documents\Models\Template;

final class CreateTemplate
{
    public function __construct(private readonly AuditTrail $audit, private readonly AccessControl $access) {}

    /**
     * @param  array{
     *     brand_id: int|null,
     *     kind: string,
     *     name: string,
     *     layout: array<string, mixed>,
     *     body: array<string, mixed>,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, array $data): Template
    {
        if ($data['brand_id'] !== null && ! BrandProfile::query()->where('organization_id', $organization->id)->whereKey($data['brand_id'])->exists()) {
            throw ValidationException::withMessages(['brand_id' => 'Selected brand profile does not belong to this organisation.']);
        }

        $name = trim($data['name']);

        return DB::transaction(function () use ($organization, $actor, $data, $name): Template {
            // The tenant row exists even for a brand-new template name. Locking
            // it serializes revision allocation without locking an aggregate.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $maxRev = Template::query()
                ->where('organization_id', $organization->id)
                ->where('name', $name)
                ->max('revision');

            $actor = $this->access->lockGlobalPermission($organization, $actor, 'documents.templates.view');
            $actor = $this->access->lockGlobalPermission($organization, $actor, is_numeric($maxRev) ? 'documents.templates.update' : 'documents.templates.create');
            if ($data['brand_id'] !== null) {
                $actor = $this->access->lockGlobalPermission($organization, $actor, 'documents.brands.view');
            }
            $revision = (is_numeric($maxRev) ? (int) $maxRev : 0) + 1;

            $template = Template::create([
                'organization_id' => $organization->id,
                'brand_id' => $data['brand_id'],
                'kind' => trim($data['kind']),
                'name' => $name,
                'revision' => $revision,
                'layout' => $data['layout'],
                'body' => $data['body'],
            ]);

            $this->audit->record($organization, $actor, 'documents.template.created', 'template', $template->id, [
                'name' => $template->name,
                'revision' => $revision,
            ]);

            return $template;
        });
    }
}
