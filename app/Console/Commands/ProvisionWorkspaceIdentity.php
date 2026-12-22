<?php

namespace App\Console\Commands;

use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('workspace:provision-identity {email} {name} {--confirm : Confirm a production write}')]
#[Description('Provision an unverified account only; no passwords, access, or email are issued.')]
final class ProvisionWorkspaceIdentity extends Command
{
    use ProfileValidationRules;

    public function handle(): int
    {
        if ($this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the target deployment and authorised identity with --confirm.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('email')));
        $name = trim((string) $this->argument('name'));
        $validator = Validator::make(['name' => $name, 'email' => $email], $this->profileRules());
        if ($validator->fails() || User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            $this->components->error('An existing identity or invalid name/email prevents provisioning.');

            return self::FAILURE;
        }

        try {
            $user = User::query()->create([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->components->error('This identity already exists. No account was changed.');

            return self::FAILURE;
        }

        Log::notice('workspace.identity.provisioned', ['user_id' => $user->getKey(), 'channel' => 'operator']);
        $this->components->info('Unverified identity provisioned. No access granted or email sent.');

        return self::SUCCESS;
    }
}
