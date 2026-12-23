<?php

namespace Modules\Publishing\Console\Commands;

use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Publishing\Actions\PrepareElcomwareWebsite;

#[Signature('workspace:prepare-public-site {membership : Explicit editor membership ID} {--apply-setup : Create the initial bilingual site and media libraries} {--confirm : Confirm a production setup write}')]
#[Description('Preview or prepare the first Elcomware website without importing or publishing content.')]
final class PrepareElcomwareWebsiteCommand extends Command
{
    public function handle(PrepareElcomwareWebsite $prepare): int
    {
        $apply = (bool) $this->option('apply-setup');
        if ($apply && $this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the intended production setup write before applying.');

            return self::FAILURE;
        }
        $id = filter_var($this->argument('membership'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $actor = $organization && $id ? Membership::query()->where('organization_id', $organization->id)->find($id) : null;
        if (! $organization || ! $actor) {
            $this->components->error('Select an explicit editor on the Elcomware organisation.');

            return self::FAILURE;
        }
        try {
            $result = $prepare->handle($organization, $actor, $apply);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->components->error('The editor no longer has the required permission.');

            return self::FAILURE;
        }
        $this->components->info(match ($result['status']) {
            'ready' => 'Ready to prepare the bilingual site and libraries. No writes made.',
            'created' => 'Prepared website and libraries. No content imported or published.',
            'unchanged' => 'Website already prepared. No writes made.',
        });
        if ($result['site'] !== null) {
            $this->components->info('Website ID: '.$result['site']);
        }

        return self::SUCCESS;
    }
}
