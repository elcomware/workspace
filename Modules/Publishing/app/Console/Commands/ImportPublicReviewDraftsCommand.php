<?php

namespace Modules\Publishing\Console\Commands;

use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Publishing\Actions\ImportPublicReviewDrafts;
use Modules\Publishing\Models\Site;

#[Signature('workspace:import-public-review-drafts {membership : Explicit editor membership ID} {site : Primary website ID} {--apply-drafts : Create the eight initial bilingual route drafts} {--manifest-sha= : Canonical review manifest SHA256} {--confirm : Confirm a production draft write}')]
#[Description('Preview or create the first Elcomware editorial drafts, without publishing or importing demo data.')]
final class ImportPublicReviewDraftsCommand extends Command
{
    public function handle(ImportPublicReviewDrafts $import): int
    {
        $apply = (bool) $this->option('apply-drafts');
        if ($apply && $this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the intended production draft write before applying.');

            return self::FAILURE;
        }
        $path = base_path('deploy/production/content-review/manifest.json');
        $raw = is_file($path) ? file_get_contents($path) : false;
        if ($raw === false) {
            $this->components->error('The versioned review manifest is required.');

            return self::FAILURE;
        }
        $manifest = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256', json_encode(self::ordered($manifest), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($apply && ! hash_equals($fingerprint, (string) $this->option('manifest-sha'))) {
            $this->components->error('The exact manifest fingerprint is required to apply drafts.');

            return self::FAILURE;
        }
        if ($manifest['schema'] !== 1 || $manifest['target']['organization'] !== 'elcomware-studio' || $manifest['target']['site'] !== 'elcomware.com') {
            $this->components->error('The reviewed Elcomware manifest is required.');

            return self::FAILURE;
        }
        $membershipId = filter_var($this->argument('membership'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $siteId = filter_var($this->argument('site'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $organization = Organization::query()->where('slug', 'elcomware-studio')->first();
        $actor = $organization && $membershipId ? Membership::query()->where('organization_id', $organization->id)->find($membershipId) : null;
        $site = $organization && $siteId ? Site::query()->where('organization_id', $organization->id)->find($siteId) : null;
        if (! $organization || ! $actor || ! $site) {
            $this->components->error('Select an explicit editor and website on the Elcomware organisation.');

            return self::FAILURE;
        }
        try {
            $result = $import->handle($organization, $actor, $site, $manifest, $apply);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->components->error('The editor no longer has the required permission.');

            return self::FAILURE;
        }
        $this->components->info('Review manifest SHA256: '.$fingerprint);
        $this->components->info(match ($result) {
            'ready' => 'Ready to create four bilingual editorial drafts. No writes made.',
            'created' => 'Created four bilingual editorial drafts. Nothing published.',
            default => 'Exact reviewed drafts already exist. No writes made.',
        });

        return self::SUCCESS;
    }

    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::ordered(...), $value);
    }
}
