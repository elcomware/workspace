<?php

namespace Modules\Communications\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Communications\Models\Notification;

final class SendNotification
{
    /** @param array{member_id: int, title: string, body: string, link: string|null} $data */
    public function handle(Organization $organization, array $data): Notification
    {
        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['member_id'])->exists()) {
            throw ValidationException::withMessages(['member_id' => 'Recipient must belong to this organisation.']);
        }

        return DB::transaction(fn (): Notification => Notification::create([
            'organization_id' => $organization->id,
            'member_id' => $data['member_id'],
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'link' => $data['link'] !== null && trim($data['link']) !== '' ? trim($data['link']) : null,
            'read_at' => null,
        ]));
    }
}
