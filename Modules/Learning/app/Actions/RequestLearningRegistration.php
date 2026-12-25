<?php

namespace Modules\Learning\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;

final class RequestLearningRegistration
{
    public function handle(User $user, string $key): LearningRegistration
    {
        return DB::transaction(function () use ($user, $key): LearningRegistration {
            $offering = LearningOffering::query()->where('public_key', $key)->lockForUpdate()->first();
            $verified = User::query()->whereKey($user->id)->whereNotNull('email_verified_at')->lockForUpdate()->first();
            if ($offering === null || $verified === null || $offering->state !== 'open' || ($offering->ends_at !== null && $offering->ends_at <= now())) {
                throw ValidationException::withMessages(['offering' => __('This offering is not available.')]);
            }

            if (DB::table('learning_paid_policies')->where('organization_id', $offering->organization_id)->where('offering_id', $offering->id)->exists()) {
                throw ValidationException::withMessages(['offering' => __('This offering requires a verified training purchase.')]);
            }

            return LearningRegistration::query()->firstOrCreate(['organization_id' => $offering->organization_id, 'offering_id' => $offering->id, 'user_id' => $verified->id], ['state' => 'requested']);
        });
    }
}
