<?php

namespace Modules\Media\Console;

use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Media\Services\ReviewedLaunchMedia;

#[Signature('workspace:review-launch-media {membership : Explicit editor membership ID} {--apply-private : Stage reviewed source assets privately} {--manifest-sha= : Canonical review manifest SHA256} {--confirm : Confirm a production private media write}')]
#[Description('Verify the launch media inventory or stage the fixed reviewed assets privately, without publishing.')]
final class ReviewLaunchMediaCommand extends Command
{
    public function handle(ReviewedLaunchMedia $intake): int
    {
        $apply = (bool) $this->option('apply-private');
        if ($apply && $this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the intended private media write before applying.');

            return self::FAILURE;
        }
        $file = base_path('deploy/production/content-review/manifest.json');
        $raw = is_file($file) ? file_get_contents($file) : false;
        if ($raw === false) {
            $this->components->error('The versioned review manifest is required.');

            return self::FAILURE;
        }
        $manifest = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256', json_encode(self::ordered($manifest), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        if ($apply && ! hash_equals($fingerprint, (string) $this->option('manifest-sha'))) {
            $this->components->error('The exact review manifest fingerprint is required.');

            return self::FAILURE;
        }
        if ($manifest['schema'] !== 1 || $manifest['target']['organization'] !== 'elcomware-studio') {
            $this->components->error('The reviewed Elcomware manifest is required.');

            return self::FAILURE;
        }
        $id = filter_var($this->argument('membership'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        $actor = $org && $id ? Membership::query()->where('organization_id', $org->id)->find($id) : null;
        if (! $org || ! $actor) {
            $this->components->error('Select an explicit editor in the Elcomware organisation.');

            return self::FAILURE;
        }
        try {
            $stats = $intake->handle($org, $actor, $manifest, $fingerprint, $apply);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->components->error('The editor does not have the required access.');

            return self::FAILURE;
        }
        $this->components->info('Review manifest SHA256: '.$fingerprint);
        $this->components->info(sprintf('Verified: %d, staged: %d, unchanged: %d. Nothing published.', $stats['ready'], $stats['created'], $stats['unchanged']));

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
