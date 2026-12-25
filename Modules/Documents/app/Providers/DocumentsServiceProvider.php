<?php

namespace Modules\Documents\Providers;

use App\Contracts\Commerce\DigitalCapabilities;
use App\Contracts\Commerce\GenerationInputPreparation;
use App\Contracts\Commerce\GenerationOutputRenderer;
use App\Contracts\Commerce\GenerationPayloadAuthority;
use App\Contracts\Documents\DocumentLibrary;
use App\Contracts\Documents\DocumentRevisions;
use App\Contracts\Documents\LetterDrafts;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Documents\Console\PurgeSignaturePayloads;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Services\Commerce\DocumentGenerationOutputRenderer;
use Modules\Documents\Services\Commerce\DocumentGenerationPayloads;
use Modules\Documents\Services\Commerce\DocumentGenerationRegistry;
use Modules\Documents\Services\Contracts\DocumentRevisionDirectory;
use Modules\Documents\Services\Contracts\StudioDocumentLibrary;
use Modules\Documents\Services\Contracts\StudioLetterDrafts;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DocumentsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Documents';

    protected string $nameLower = 'documents';

    /** @var string[] */
    protected array $commands = [PurgeSignaturePayloads::class];

    /** @var string[] */
    protected array $providers = [
        RouteServiceProvider::class,
    ];

    /**
     * Core contracts this module implements.
     *
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        DigitalCapabilities::class => DocumentGenerationRegistry::class,
        GenerationPayloadAuthority::class => DocumentGenerationPayloads::class,
        GenerationInputPreparation::class => DocumentGenerationPayloads::class,
        GenerationOutputRenderer::class => DocumentGenerationOutputRenderer::class,
        DocumentLibrary::class => StudioDocumentLibrary::class,
        DocumentRevisions::class => DocumentRevisionDirectory::class,
        LetterDrafts::class => StudioLetterDrafts::class,
    ];

    public function boot(): void
    {
        parent::boot();
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->command('commerce:purge-signature-payloads')->everyFifteenMinutes()->withoutOverlapping();
        });

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'document_version' => DocumentVersion::class,
        ]);
    }
}
