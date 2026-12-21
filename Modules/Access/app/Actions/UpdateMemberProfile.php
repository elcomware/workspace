<?php

namespace Modules\Access\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Modules\Access\Models\MemberProfile;
use Modules\Access\Services\AuditLogger;

final class UpdateMemberProfile
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{display_name: string, phone?: string|null, bio?: string|null, theme: string, notify?: array<string, mixed>} $data */
    public function handle(Organization $organization, Membership $actor, array $data): MemberProfile
    {
        $profile = MemberProfile::query()->updateOrCreate(
            [
                'organization_id' => $organization->id,
                'member_id' => $actor->id,
            ],
            [
                'display_name' => trim($data['display_name']),
                'phone' => isset($data['phone']) && trim($data['phone']) !== '' ? trim($data['phone']) : null,
                'bio' => isset($data['bio']) && trim($data['bio']) !== '' ? trim($data['bio']) : null,
                'theme' => $data['theme'],
                'notify' => $data['notify'] ?? ['approvals' => true, 'invitations' => true],
            ],
        );

        $this->audit->record($organization, $actor, 'member.profile_updated', 'member_profile', $profile->id, [
            'display_name' => $profile->display_name,
            'theme' => $profile->theme,
        ]);

        return $profile;
    }
}
