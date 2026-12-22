<?php

namespace Modules\Operations\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\ProcurementApprovals;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Operations\Models\PurchaseOrder;

final class SubmitPurchaseOrderForReview
{
    public function __construct(private readonly ProcurementApprovals $approvals, private readonly AccessControl $access, private readonly AuditTrail $audit) {}

    public function handle(Organization $org, Membership $actor, PurchaseOrder $order, int $reviewerId): PurchaseOrder
    {
        return DB::transaction(function () use ($org, $actor, $order, $reviewerId): PurchaseOrder {
            $user = User::findOrFail($actor->user_id);
            abort_unless($actor->organization_id === $org->id && $user->hasVerifiedEmail() && $this->access->hasPermission($user, $org, 'operations.manage'), 403);
            $current = PurchaseOrder::query()->where('organization_id', $org->id)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'draft' || $current->approval_id !== null) {
                throw ValidationException::withMessages(['reviewer_id' => __('This order has already been submitted or is not a draft.')]);
            }
            $approval = $this->approvals->open($org, $actor, $reviewerId, self::binding($current));
            $current->update(['approval_id' => $approval]);
            $this->audit->record($org, $actor, 'operations.po.submitted', 'purchase_order', $current->id, ['approval_id' => $approval]);

            return $current;
        });
    }

    public static function binding(PurchaseOrder $order): string
    {
        $lines = $order->lines()->where('organization_id', $order->organization_id)->orderBy('id')->get();

        return hash('sha256', json_encode([
            'procurement_order', $order->organization_id, $order->id, $order->reference, $order->vendor_id,
            $order->project_id, $order->currency, $order->ordered_on->toDateString(),
            $lines->map(static fn ($line): array => [$line->id, $line->description, (string) $line->quantity, (string) $line->unit_price])->all(),
        ], JSON_THROW_ON_ERROR));
    }
}
