<?php

namespace Modules\Payroll\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\People\EmploymentTerms;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Payroll\Models\Payslip;

/**
 * The payroll voucher workflow: HR saves or submits a contract's monthly
 * voucher, an independent finance reviewer approves or returns it, and an
 * approved voucher is marked paid with a payment reference.
 */
final class ProcessVoucher
{
    public function __construct(
        private readonly PreparePayRun $runs,
        private readonly EmploymentTerms $terms,
        private readonly AuditTrail $audit,
        private readonly AccessControl $access,
    ) {}

    /** HR: create or update the voucher of a contract for a month ("Y-m"). */
    public function prepare(Organization $organization, Membership $actor, int $contractId, string $month, float $bonus, string $notes, bool $submit): Payslip
    {
        $term = $this->terms->find($organization->id, $contractId);
        if ($term === null || ! $term->covers($month)) {
            throw ValidationException::withMessages(['contract' => 'This contract does not cover the selected month. Review its dates and signature before continuing.']);
        }
        $starts = Carbon::parse($month.'-01');

        return DB::transaction(function () use ($organization, $actor, $term, $starts, $bonus, $notes, $submit): Payslip {
            $run = $this->runs->openRun($organization, $actor, $starts->toDateString(), $starts->copy()->endOfMonth()->toDateString(), $term->currency);
            $existing = Payslip::query()->where('organization_id', $organization->id)->where('run_id', $run->id)->where('contract_id', $term->contractId)->lockForUpdate()->first();
            $this->runs->assertMayPrepare($organization, $actor);
            if ($existing !== null && ! in_array($existing->status, ['draft', 'returned'], true)) {
                throw ValidationException::withMessages(['status' => 'This voucher is with Finance and can no longer be edited.']);
            }
            $status = $submit ? 'submitted' : 'draft';
            $payslip = $this->runs->writePayslip($organization, $actor, $run, $term, $existing, $bonus, [
                'status' => $status,
                'notes' => $notes !== '' ? $notes : null,
                'comment' => null,
                'decided_by' => null,
            ]);
            if ((float) $payslip->net < 0) {
                throw ValidationException::withMessages(['bonus' => 'Review the bonus and deductions. Net pay cannot be negative.']);
            }
            $this->log($organization, $actor, $payslip, $status, $notes);

            return $payslip;
        });
    }

    /** Finance: approve or return a submitted voucher. */
    public function decide(Organization $organization, Membership $actor, Payslip $payslip, bool $approve, string $comment): Payslip
    {
        return DB::transaction(function () use ($organization, $actor, $payslip, $approve, $comment): Payslip {
            $locked = $this->lockedForTransition($organization, $actor, $payslip->id, 'submitted');
            $status = $approve ? 'approved' : 'returned';
            $locked->forceFill([
                'status' => $status,
                'comment' => $comment,
                'decided_by' => $actor->id,
                'approved_on' => $approve ? now()->toDateString() : null,
            ]);
            $this->log($organization, $actor, $locked, $status, $comment);

            return $locked;
        });
    }

    /** Finance: record the payment of an approved voucher. */
    public function pay(Organization $organization, Membership $actor, Payslip $payslip, string $paidOn, string $reference): Payslip
    {
        return DB::transaction(function () use ($organization, $actor, $payslip, $paidOn, $reference): Payslip {
            $locked = $this->lockedForTransition($organization, $actor, $payslip->id, 'approved');
            $locked->forceFill(['status' => 'paid', 'paid_on' => $paidOn, 'payment_reference' => $reference, 'decided_by' => $actor->id]);
            $this->log($organization, $actor, $locked, 'paid', $reference);

            return $locked;
        });
    }

    private function lockedForTransition(Organization $organization, Membership $actor, int $payslipId, string $expected): Payslip
    {
        // The routed record can predate another decision or payment. This lock holds
        // through status, trail and audit persistence, so only one request can advance it.
        $payslip = Payslip::query()->where('organization_id', $organization->id)->whereKey($payslipId)->lockForUpdate()->first();
        $user = $actor->user()->first();
        abort_unless($actor->organization_id === $organization->id && $user !== null && $this->access->hasPermission($user, $organization, 'finance.manage'), 403);

        if ($payslip === null || $payslip->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'This voucher has changed. Review the latest version.']);
        }
        $term = $this->terms->find($organization->id, $payslip->contract_id);
        if ($payslip->prepared_by === $actor->id || ($term !== null && $term->membershipId === $actor->id)) {
            throw ValidationException::withMessages(['status' => 'Another authorised reviewer must handle this voucher.']);
        }

        return $payslip;
    }

    private function log(Organization $organization, Membership $actor, Payslip $payslip, string $status, string $note): void
    {
        $trail = $payslip->trail ?? [];
        $trail[] = ['by' => $actor->id, 'at' => now()->toIso8601String(), 'status' => $status, 'note' => $note];
        $payslip->forceFill(['trail' => $trail])->save();
        $this->audit->record($organization, $actor, 'payroll.voucher.'.$status, 'payslip', $payslip->id, ['status' => $status]);
    }
}
