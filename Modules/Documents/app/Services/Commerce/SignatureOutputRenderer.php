<?php

namespace Modules\Documents\Services\Commerce;

use App\Contracts\Commerce\GeneratedOutputBytes;
use App\Contracts\Commerce\GenerationOutputRenderer;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Internal execution adapter: actual running reservation witness, no arbitrary caller fields/HTML. */
final class SignatureOutputRenderer implements GenerationOutputRenderer
{
    public function __construct(private readonly SignaturePayloads $payloads) {}

    public function render(int $organizationId, int $reservationId, string $executionId): ?GeneratedOutputBytes
    {
        $prepared = DB::transaction(fn () => $this->payloads->fieldsForRunningExecution($organizationId, $reservationId, $executionId));
        if ($prepared === null) {
            return null;
        }

        // The bounded payload witness transaction is closed before deterministic rendering.
        return new GeneratedOutputBytes(SignatureRenderer::FORMAT, $prepared['witness']->payloadDigest, SignatureRenderer::render($prepared['fields']));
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
