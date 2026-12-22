<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Account preparation only. Call after authorizing the invitation to a specific destination. */
final class InvitedIdentity
{
    public function resolve(string $email, string $name): User
    {
        $email = Str::lower(trim($email));
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:254'])->fails()) {
            $this->unavailable();
        }

        $existing = $this->existing($email);
        if ($existing !== null) {
            return $existing;
        }

        try {
            // The savepoint permits a fresh read after a competing insert on PostgreSQL.
            return DB::transaction(static fn (): User => User::query()->create([
                'name' => Str::limit(trim($name) ?: $email, 255, ''),
                'email' => $email,
                'password' => Str::random(64),
            ]));
        } catch (UniqueConstraintViolationException) {
            return $this->existing($email) ?? $this->unavailable();
        }
    }

    private function existing(string $email): ?User
    {
        $users = User::query()->whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        if ($users->count() > 1) {
            $this->unavailable();
        }

        return $users->first();
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['email' => __('The invitation could not be prepared for this email address.')]);
    }
}
