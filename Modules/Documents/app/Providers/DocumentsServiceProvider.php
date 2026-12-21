<?php

namespace Modules\Documents\Providers;

use App\Contracts\Documents\DocumentLibrary;
use App\Contracts\Documents\DocumentRevisions;
use App\Contracts\Documents\LetterDrafts;
use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Documents\Models\DocumentVersion;
use Modules\Documents\Services\Contracts\DocumentRevisionDirectory;
use Modules\Documents\Services\Contracts\StudioDocumentLibrary;
use Modules\Documents\Services\Contracts\StudioLetterDrafts;
use Nwidart\Modules\Support\ModuleServiceProvider;

class DocumentsServiceProvider extends ModuleServiceProvider
{
    protected string $name = 'Documents';

    protected string $nameLower = 'documents';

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
        DocumentLibrary::class => StudioDocumentLibrary::class,
        DocumentRevisions::class => DocumentRevisionDirectory::class,
        LetterDrafts::class => StudioLetterDrafts::class,
    ];

    public function boot(): void
    {
        parent::boot();

        // Polymorphic aliases for this module's records (media attachments point at them).
        Relation::morphMap([
            'document_version' => DocumentVersion::class,
        ]);
    }
}
