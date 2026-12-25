<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\Approvals;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Finance\Actions\LinkAcceptedOrderInvoice;
use Modules\Finance\Services\OrderReceiptRegister;
use Modules\Finance\Services\OrderReceiptReviews;
use Symfony\Component\HttpFoundation\Response;

/** Staff presentation only. Never flash proof input or put protected review evidence in Inertia props. */
final class OrderReceiptReviewController
{
    public function __construct(private readonly AccessControl $access, private readonly Approvals $approvals, private readonly OrderReceiptRegister $register, private readonly OrderReceiptReviews $reviews) {}

    public function index(Request $request, Organization $organization): Response
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['open' => ['nullable', 'integer', 'min:1'], 'table' => ['nullable', 'string', 'max:8000']]);
        $table = json_decode($request->string('table')->toString(), true, 8);
        if (is_array($table)) {
            $table['perPage'] = max(1, min(50, (int) ($table['perPage'] ?? 10)));
            $request->merge(['table' => json_encode($table, JSON_THROW_ON_ERROR)]);
        }
        $response = Inertia::render('finance/order-receipts', [
            'organization' => ['slug' => $organization->slug, 'name' => $organization->name],
            ...$this->register->page($organization, $actor, $this->access->hasPermission($request->user(), $organization, 'access.manage'), $request->filled('open') ? $request->integer('open') : null),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function orders(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $this->manager($request, $organization);
            $data = $this->validate($request, ['search' => ['nullable', 'string', 'max:100']]);

            return ['orders' => $this->register->orderChoices($organization, (string) ($data['search'] ?? ''))];
        });
    }

    public function options(Request $request, Organization $organization, int $order): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $order): array {
            $actor = $this->manager($request, $organization);

            return $this->register->options($organization, $order) + ['reviewers' => $this->approvals->configurationReviewers($organization->id, $actor->user_id, $actor->user_id)];
        });
    }

    public function sources(Request $request, Organization $organization, int $order): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $order): array {
            $this->manager($request, $organization);
            $data = $this->validate($request, ['reference' => ['required', 'string', 'max:160']]);

            return ['sources' => $this->register->sources($organization, $order, $data['reference'])];
        });
    }

    public function link(Request $request, Organization $organization, LinkAcceptedOrderInvoice $link): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $link): array {
            $actor = $this->manager($request, $organization);
            $data = $this->validate($request, ['order_id' => ['required', 'integer', 'min:1'], 'invoice_id' => ['required', 'integer', 'min:1']]);
            $binding = $link->handle($organization, $actor, (int) $data['order_id'], (int) $data['invoice_id']);

            return ['id' => $binding->id];
        }, 201);
    }

    public function store(Request $request, Organization $organization): JsonResponse
    {
        return $this->respond(function () use ($request, $organization): array {
            $actor = $this->manager($request, $organization);
            $data = $this->validate($request, [
                'order_id' => ['required', 'integer', 'min:1'], 'bank_id' => ['required', 'integer', 'min:1'], 'transaction_id' => ['required', 'integer', 'min:1'],
                'reviewer_id' => ['required', 'integer', 'min:1'], 'payer' => ['required', 'string', 'max:120'], 'evidence' => ['required', 'string', 'max:160'],
            ]);
            $receipt = $this->reviews->submit($organization, $actor, (int) $data['order_id'], (int) $data['bank_id'], (int) $data['transaction_id'], (int) $data['reviewer_id'], $data['payer'], $data['evidence']);

            return ['id' => $receipt->id, 'status' => $receipt->status];
        }, 201);
    }

    public function review(Request $request, Organization $organization, int $receipt): JsonResponse
    {
        return $this->respond(fn (): array => $this->reviews->review($organization, $this->actor($request), $receipt));
    }

    public function decide(Request $request, Organization $organization, int $receipt): JsonResponse
    {
        return $this->respond(function () use ($request, $organization, $receipt): array {
            $data = $this->validate($request, ['binding' => ['required', 'regex:/^[a-f0-9]{64}$/D'], 'decision' => ['required', 'in:approved,rejected']]);

            return ['status' => $this->reviews->decide($organization, $this->actor($request), $receipt, $data['binding'], $data['decision'])->status];
        });
    }

    private function manager(Request $request, Organization $organization): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);

        return $this->actor($request);
    }

    private function actor(Request $request): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $actor;
    }

    /**
     * @param  array<string,list<string>>  $rules
     * @return array<string,mixed>
     */
    private function validate(Request $request, array $rules): array
    {
        return Validator::make($request->all(), $rules)->validate();
    }

    /** @param callable():array<string,mixed> $action */
    private function respond(callable $action, int $status = 200): JsonResponse
    {
        try {
            return response()->json($action(), $status, ['Cache-Control' => 'private, no-store']);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, ['Cache-Control' => 'private, no-store']);
        }
    }
}
