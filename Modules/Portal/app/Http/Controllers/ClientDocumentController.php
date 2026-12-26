<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Finance\BuyerPaymentReceipt;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Models\User;
use App\Support\PublicCommerce;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use JsonException;
use Modules\Portal\Services\ClientDocumentProjectScopes;
use Modules\Portal\Services\ClientDocumentRegister;
use Symfony\Component\HttpFoundation\Response;

final readonly class ClientDocumentController
{
    private const KINDS = ['certificate', 'completion', 'transcript', 'deliverable', 'invoice', 'purchase', 'generated'];

    public function index(Request $request, ClientDocumentRegister $register, ClientDocumentProjectScopes $scopes, BuyerPaymentReceipt $receipts): Response
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User && $viewer->hasVerifiedEmail(), 403);
        $valid = $request->validate(['kind' => ['nullable', Rule::in(['all', ...self::KINDS])], 'search' => ['nullable', 'string', 'max:100'], 'cursor' => ['nullable', 'string', 'max:2048'], 'selected' => ['nullable', 'string', 'max:64', 'regex:/^[a-z]+:[1-9][0-9]*$/D']]);
        $kind = ClientDocumentKind::tryFrom($valid['kind'] ?? 'all');
        $search = trim($valid['search'] ?? '');
        $after = isset($valid['cursor']) ? $this->cursor($valid['cursor'], $viewer->id, $kind, $search) : null;
        $projects = $scopes->forUser($viewer);
        $result = $register->read($viewer, $kind, $search, $after, $projects);
        $selected = $result['rows'][0] ?? null;
        if (isset($valid['selected'])) {
            foreach ($result['rows'] as $entry) {
                if ($entry->kind->value.':'.$entry->id === $valid['selected']) {
                    $selected = $entry;
                    break;
                }
            }
        }
        $next = $result['next'];
        $token = $next === null ? null : Crypt::encryptString(json_encode([$viewer->id, $kind?->value, $search, $next->date, $next->kind->value, $next->id], JSON_THROW_ON_ERROR));
        $receiptUrl = null;
        if ($selected?->kind === ClientDocumentKind::Purchase && $selected->reference !== null) {
            $seller = PublicCommerce::buyerSeller($viewer);
            if ($seller !== null && $receipts->read($seller, $viewer, $selected->id) !== null) {
                $receiptUrl = route('portal.commerce.payment.receipt', ['reference' => $selected->reference], false);
            }
        }
        $generationResultUrl = $selected?->kind === ClientDocumentKind::Generated && config('commerce-generation-results.enabled') === true
            ? route('portal.commerce.generations.result', ['grantId' => $selected->id], false) : null;
        $documents = ['rows' => $result['rows'], 'selected' => $selected, 'receiptUrl' => $receiptUrl, 'generationResultUrl' => $generationResultUrl, 'generationCsrf' => $generationResultUrl === null ? null : $request->session()->token(), 'kind' => $kind === null ? 'all' : $kind->value, 'search' => $search, 'cursor' => $valid['cursor'] ?? null, 'nextCursor' => $token, 'kinds' => self::KINDS];
        $headers = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer'];
        if ($request->expectsJson()) {
            return response()->json($documents)->withHeaders($headers);
        }
        $response = Inertia::render('portal/documents', ['documents' => $documents, 'projects' => array_map(fn (ClientDocumentProjectScope $scope) => ['url' => $scope->url, 'name' => $scope->name], $projects), 'commerceOrdersUrl' => PublicCommerce::ordersUrl($viewer)])->toResponse($request);
        $response->headers->add($headers);

        return $response;
    }

    private function cursor(string $token, int $viewer, ?ClientDocumentKind $filter, string $search): ClientDocumentCursor
    {
        try {
            $value = json_decode(Crypt::decryptString($token), true, 8, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            abort(422);
        }
        abort_unless(is_array($value) && count($value) === 6 && array_is_list($value) && $value[0] === $viewer && $value[1] === $filter?->value && $value[2] === $search && is_string($value[3]) && is_string($value[4]) && is_int($value[5]) && $value[5] > 0, 422);
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value[3]);
        $kind = ClientDocumentKind::tryFrom($value[4]);
        abort_unless($date !== false && $date->format('Y-m-d') === $value[3] && $kind !== null, 422);

        return new ClientDocumentCursor($value[3], $kind, $value[5]);
    }
}
