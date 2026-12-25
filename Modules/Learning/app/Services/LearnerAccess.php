<?php

namespace Modules\Learning\Services;

use App\Models\User;
use Modules\Learning\Models\LearningGrant;

final readonly class LearnerAccess
{
    public function __construct(private PaidLearningSeats $paid) {}

    public function active(User $user, int $grantId): ?LearningGrant
    {
        if (! User::query()->whereKey($user->id)->whereNotNull('email_verified_at')->exists()) {
            return null;
        }

        $grant = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->where('state', 'active')->where('starts_at', '<=', now())->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->first();

        return $grant !== null && $this->paid->current($grant) ? $grant : null;
    }
}
