<?php

namespace Modules\Portal\Services;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Contracts\Access\AuditTrail;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Portal\Models\CommerceGuestChallenge;
use Modules\Portal\Services\Commerce\GuestCustomerRegistration;

final class CommerceGuestRegistration
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    public function __construct(private readonly CommerceGuestChallenges $proofs, private readonly AuditTrail $audit) {}

    public function register(Organization $org, string $reviewId, string $challengeId, #[\SensitiveParameter] string $secret, string $name, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $confirmation, string $consentVersion, mixed $accepted): ?GuestCustomerRegistration
    {
        $version = config('workspace.commerce_guest_account_consent_version');
        if (config('workspace.commerce_guest_registration') !== true || $accepted !== true || ! is_string($version) || preg_match('/\A[a-zA-Z0-9._:-]{1,80}\z/', $version) !== 1 || ! hash_equals($version, $consentVersion)) {
            return null;
        }

        return DB::transaction(function () use ($org, $reviewId, $challengeId, $secret, $name, $password, $confirmation, $version): ?GuestCustomerRegistration {
            $proof = $this->proofs->lockProof($org, $reviewId, $challengeId, $secret);
            if ($proof === null || ! $this->hasIdentityConstraint()) {
                return null;
            }
            [$row, $destination] = $proof;
            if ($this->existing($destination)) {
                return $this->resolve($org, $row, $version, null);
            }
            Validator::make(['name' => $name, 'password' => $password, 'password_confirmation' => $confirmation], ['name' => $this->nameRules(), 'password' => [...$this->passwordRules(), 'min:12', 'max:128']])->validate();
            try {
                $user = DB::transaction(function () use ($row, $destination, $name, $password): User {
                    $user = new User(['name' => $name, 'email' => $destination, 'password' => $password, 'locale' => $row->locale === 'fr' ? 'fr-TG' : 'en-GB']);
                    $user->forceFill(['email_verified_at' => $row->verified_at])->save();

                    return $user;
                });
            } catch (UniqueConstraintViolationException) {
                // The savepoint rolls back a losing insertion; the proof remains valid for a fresh, normal retry.
                return null;
            }

            return $this->resolve($org, $row, $version, $user->id);
        });
    }

    private function resolve(Organization $org, CommerceGuestChallenge $row, string $version, ?int $userId): GuestCustomerRegistration
    {
        $outcome = $userId === null ? 'sign_in_required' : 'created';
        $row->forceFill([
            'registration_resolved_at' => now(), 'registration_outcome' => $outcome,
            'account_consent_version' => $version, 'registered_user_id' => $userId,
            'email_destination' => null, 'session_hash' => null, 'token_hash' => null, 'sensitive_cleared_at' => now(),
        ])->save();
        $this->audit->record($org, null, 'commerce.guest.registration_resolved', 'commerce_guest_challenge', $row->id);

        return new GuestCustomerRegistration($outcome, $userId);
    }

    private function existing(#[\SensitiveParameter] string $destination): bool
    {
        return User::query()->whereRaw('lower(trim(email)) = ?', [$destination])->exists();
    }

    private function hasIdentityConstraint(): bool
    {
        if (DB::getDriverName() === 'sqlite') {
            $row = DB::selectOne("SELECT sql FROM sqlite_master WHERE type = 'index' AND tbl_name = 'users' AND name = 'users_email_normalized_unique'");

            return $row !== null && strtolower((string) $row->sql) === 'create unique index users_email_normalized_unique on users (lower(email))';
        }
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }
        $row = DB::selectOne("SELECT pg_get_expr(i.indexprs,i.indrelid) AS expression FROM pg_index i JOIN pg_class c ON c.oid=i.indexrelid WHERE i.indrelid=to_regclass('users') AND c.relname='users_email_normalized_unique' AND i.indisunique AND i.indisvalid AND i.indisready AND i.indpred IS NULL AND i.indnkeyatts=1");

        return $row !== null && in_array($row->expression, ['lower((email)::text)', 'lower(email)'], true);
    }
}
