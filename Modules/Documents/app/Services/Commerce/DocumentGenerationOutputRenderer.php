<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Commerce\GeneratedOutputBytes;
use App\Contracts\Commerce\GenerationOutputRenderer;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Internal execution adapter: actual running reservation witness, no arbitrary caller fields/HTML. */
final class DocumentGenerationOutputRenderer implements GenerationOutputRenderer
{
    public function __construct(private readonly DocumentGenerationPayloads $payloads) {}

    public function render(int $organizationId, int $reservationId, string $executionId): ?GeneratedOutputBytes
    {
        $prepared = DB::transaction(fn () => $this->payloads->fieldsForRunningExecution($organizationId, $reservationId, $executionId));
        if ($prepared === null) {
            return null;
        }

        // The bounded payload witness transaction is closed before deterministic rendering.
        $bytes = $prepared['template']->render($prepared['fields']);

        return $bytes === null ? null : new GeneratedOutputBytes('html', $prepared['witness']->payloadDigest, $bytes);
    }

    public function stillValid(int $organizationId, int $reservationId, string $executionId, string $payloadDigest): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Generation output verification requires caller transaction.');
        }
        $prepared = $this->payloads->fieldsForRunningExecution($organizationId, $reservationId, $executionId);

        return $prepared !== null && hash_equals($prepared['witness']->payloadDigest, $payloadDigest);
    }
}
