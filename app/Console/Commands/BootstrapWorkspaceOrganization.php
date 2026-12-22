<?php

namespace App\Console\Commands;

use App\Contracts\Access\NullOrganizationProvisioning;
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('workspace:bootstrap-organization {owner} {name} {slug} {currency=XOF} {--confirm : Confirm a production write}')]
#[Description('Create an organisation for an explicitly verified founding owner.')]
final class BootstrapWorkspaceOrganization extends Command
{
    public function handle(OrganizationProvisioning $provisioning): int
    {
        if ($this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the target deployment and authorised founding owner with --confirm.');

            return self::FAILURE;
        }

        if ($provisioning instanceof NullOrganizationProvisioning) {
            $this->components->error('Organisation bootstrap requires the Access module.');

            return self::FAILURE;
        }

        $email = Str::lower(trim((string) $this->argument('owner')));
        $name = trim((string) $this->argument('name'));
        $slug = Str::lower(trim((string) $this->argument('slug')));
        $currency = Str::upper(trim((string) $this->argument('currency')));
        $validator = Validator::make(compact('name', 'slug', 'currency'), [
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:organizations,slug'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/'],
        ]);
        if ($validator->fails()) {
            $this->components->error($validator->errors()->first());

            return self::FAILURE;
        }

        $matches = User::query()->whereRaw('lower(email) = ?', [$email])->limit(2)->get();
        $owner = $matches->count() === 1 ? $matches->first() : null;
        if ($owner === null || ! $owner->hasVerifiedEmail()) {
            $this->components->error('The founding owner must be an existing account with a verified email.');

            return self::FAILURE;
        }

        try {
            $organization = $provisioning->bootstrap($owner, $name, $slug, $currency);
        } catch (UniqueConstraintViolationException) {
            $this->components->error('The organisation could not be created because it conflicts with an existing record.');

            return self::FAILURE;
        }

        $this->components->info('Organisation created for the verified founding owner: '.$organization->slug);

        return self::SUCCESS;
    }
}
