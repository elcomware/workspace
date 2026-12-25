<?php

namespace Modules\Learning\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\CurriculumNode;

final readonly class CurriculumAuthority
{
    public const int MAX_NODES = 500;

    public const int MAX_LOCALES = 12;

    public function __construct(private AccessControl $access) {}

    public function lock(Organization $organization, Membership $actor): Membership
    {
        // Separate explicit learning permission may be delegated later; the existing
        // access administrator is the initial authoring authority.
        $verified = $this->access->lockGlobalPermission($organization, $actor, 'access.manage');
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();

        return $verified;
    }

    public function node(Organization $organization, int $nodeId): CurriculumNode
    {
        $node = CurriculumNode::query()->where('organization_id', $organization->id)->whereKey($nodeId)->first();

        if ($node === null) {
            $this->invalid('node', 'This curriculum item is not available.');
        }

        return $node;
    }

    public function locale(string $locale): string
    {
        if (strlen($locale) > 24 || preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8}){0,3}$/D', $locale) !== 1) {
            $this->invalid('locale', 'Choose a valid content language.');
        }

        return strtolower($locale);
    }

    public function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => __($message)]);
    }
}
