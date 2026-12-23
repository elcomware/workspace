<?php

namespace Modules\Media\Console;

use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Modules\Media\Services\LaunchSlotIntake;
use Throwable;

#[Signature('workspace:review-launch-slots {membership : Explicit editor membership ID} {--apply-private : Stage exact slot candidates privately} {--manifest-sha= : Exact slot inventory SHA256} {--confirm : Confirm a production private media write}')]
#[Description('Preview or privately stage the fixed launch slot candidates without assigning or publishing them.')]
final class ReviewLaunchSlotsCommand extends Command
{
    public function handle(LaunchSlotIntake $intake): int
    {
        $apply = (bool) $this->option('apply-private');
        if ($apply && $this->laravel->isProduction() && ! $this->option('confirm')) {
            $this->components->error('Confirm the intended private media write before applying.');

            return self::FAILURE;
        }
        $hash = hash_file('sha256', base_path('deploy/production/content-review/slot-inventory.json'));
        if ($hash === false || ($apply && ! hash_equals($hash, (string) $this->option('manifest-sha')))) {
            $this->components->error('The exact slot inventory SHA256 is required.');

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
            $stats = $intake->handle($org, $actor, $hash, $apply);
        } catch (DomainException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        } catch (AuthorizationException) {
            $this->components->error('The editor no longer has the required permission.');

            return self::FAILURE;
        } catch (Throwable) {
            $this->components->error('Private slot intake could not complete. Nothing was published or assigned. Review the operator log and retry the same inventory.');

            return self::FAILURE;
        }
        $this->components->info('Slot inventory SHA256: '.$hash);
        $this->components->info(sprintf('Verified: %d, staged: %d, unchanged: %d, reused: %d. Nothing published or assigned.', $stats['ready'], $stats['created'], $stats['unchanged'], $stats['reused']));

        return self::SUCCESS;
    }
}
