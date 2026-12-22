<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Models\BankAccount;
use Modules\Finance\Services\BankStatementImport;
use Modules\Finance\Services\FinanceEntities;

final class BankStatementImportController
{
    private const string RECEIPT = 'finance.bank-statement-preview';

    public function __construct(
        private readonly AccessControl $access,
        private readonly FinanceEntities $entities,
        private readonly BankStatementImport $statements,
    ) {}

    public function preview(Request $request, Organization $organization): JsonResponse
    {
        [$actor, $bank, $bytes] = $this->input($request, $organization);
        $request->session()->forget(self::RECEIPT);
        $review = $this->statements->classify($bank, $this->statements->parse($bytes, $bank->currency));
        $receipt = $expiresAt = null;
        if ($review['counts']['conflicts'] === 0) {
            $receipt = bin2hex(random_bytes(32));
            $expires = now()->addMinutes(15);
            $expiresAt = $expires->toISOString();
            $request->session()->put(self::RECEIPT, [
                'receipt' => $receipt, 'expires' => $expires->timestamp,
                'scope' => $this->scope($actor, $bank, $bytes),
            ]);
        }

        return $this->reply(['bank' => $this->bank($bank), 'receipt' => $receipt, 'expiresAt' => $expiresAt] + $review);
    }

    public function commit(Request $request, Organization $organization): JsonResponse
    {
        [$actor, $bank, $bytes] = $this->input($request, $organization);
        $request->validate(['receipt' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'], 'confirmed' => ['required', 'accepted']]);
        $receipt = $request->session()->get(self::RECEIPT);
        if (! is_array($receipt) || ! is_string($receipt['receipt'] ?? null)
            || ! is_int($receipt['expires'] ?? null) || $receipt['expires'] <= now()->timestamp
            || ($receipt['scope'] ?? null) !== $this->scope($actor, $bank, $bytes)
            || ! hash_equals($receipt['receipt'], $request->string('receipt')->toString())) {
            throw ValidationException::withMessages(['receipt' => __('This bank statement preview is no longer valid. Preview the file again.')]);
        }

        $rows = $this->statements->parse($bytes, $bank->currency);
        try {
            $counts = $this->statements->commit($organization, $actor, $request->user(), $bank, $rows);
        } catch (UniqueConstraintViolationException) {
            // Also stop if a writer outside this importer used a reserved reference.
            $counts = null;
        }
        $request->session()->forget(self::RECEIPT);
        if ($counts === null) {
            return $this->reply([
                'message' => __('A bank statement reference now conflicts with an existing transaction. Preview the file again.'),
                'requiresPreview' => true,
            ], 409);
        }

        return $this->reply(['bank' => $this->bank($bank), 'counts' => $counts]);
    }

    /** @return array{Membership, BankAccount, string} */
    private function input(Request $request, Organization $organization): array
    {
        // AccessControl includes the access.manage override.
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 404);
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'bank_id' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:1024'],
        ]);
        $entity = $this->entities->current($request, $organization);
        $bank = BankAccount::query()->ofEntity($organization->id, $entity->id)->whereKey($request->integer('bank_id'))->firstOrFail();
        if ($bank->currency !== $entity->currency || preg_match('/\A[A-Z]{3}\z/', $bank->currency) !== 1) {
            throw ValidationException::withMessages(['bank_id' => __('The bank account must use the selected entity currency to import a statement.')]);
        }
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        return [$actor, $bank, $file->getContent()];
    }

    /** @return array{id: int, name: string, currency: string} */
    private function bank(BankAccount $bank): array
    {
        return ['id' => $bank->id, 'name' => $bank->name, 'currency' => $bank->currency];
    }

    /** @return array{actor: int, organization: int, entity: int, bank: int, currency: string, fileHash: string} */
    private function scope(Membership $actor, BankAccount $bank, string $bytes): array
    {
        return ['actor' => $actor->id, 'organization' => $bank->organization_id, 'entity' => $bank->legal_entity_id,
            'bank' => $bank->id, 'currency' => $bank->currency, 'fileHash' => hash('sha256', $bytes)];
    }

    /** @param array<string, mixed> $payload */
    private function reply(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status, ['Cache-Control' => 'private, no-store']);
    }
}
