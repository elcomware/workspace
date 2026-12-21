<?php

namespace Modules\Payroll\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Payroll\Actions\CreatePayComponent;
use Modules\Payroll\Actions\PreparePayRun;
use Modules\Payroll\Actions\ProcessVoucher;
use Modules\Payroll\Models\Payslip;
use Modules\Payroll\Services\PayrollDashboardData;

final class PayrollController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, PayrollDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('payroll/index', $data->forOrganization($organization, $membership));
    }

    public function storeComponent(Request $request, Organization $organization, CreatePayComponent $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'payroll.manage'), 403);
        $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'label' => ['required', 'string', 'max:140'],
            'category' => ['required', 'string', 'in:earning,deduction,employer_contribution'],
            'payer' => ['required', 'string', 'in:employer,employee'],
            'taxable' => ['sometimes', 'boolean'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'code' => $request->string('code')->toString(),
            'label' => $request->string('label')->toString(),
            'category' => $request->string('category')->toString(),
            'payer' => $request->string('payer')->toString(),
            'taxable' => $request->boolean('taxable'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pay component created.']);

        return back();
    }

    public function storeRun(Request $request, Organization $organization, PreparePayRun $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'payroll.manage'), 403);
        $request->validate([
            'starts' => ['required', 'date'],
            'ends' => ['required', 'date', 'after_or_equal:starts'],
            'currency' => ['required', 'string', 'size:3'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'starts' => $request->string('starts')->toString(),
            'ends' => $request->string('ends')->toString(),
            'currency' => $request->string('currency')->toString(),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pay run prepared.']);

        return back();
    }

    public function storeVoucher(Request $request, Organization $organization, ProcessVoucher $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'payroll.manage'), 403);
        $request->validate([
            'contract' => ['required', 'integer'],
            'period' => ['required', 'date_format:Y-m'],
            'bonus' => ['required', 'integer', 'min:0', 'max:10000000000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'submit' => ['required', 'boolean'],
        ]);
        $submit = $request->boolean('submit');
        $action->prepare(
            $organization,
            $this->actor($request),
            $request->integer('contract'),
            $request->string('period')->toString(),
            (float) $request->integer('bonus'),
            trim($request->string('notes')->toString()),
            $submit,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payroll voucher · '.($submit ? 'Submitted' : 'Draft')]);

        return back();
    }

    public function decideVoucher(Request $request, Organization $organization, Payslip $payslip, ProcessVoucher $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        abort_unless($payslip->organization_id === $organization->id, 404);
        $request->validate(['action' => ['required', 'in:approve,return'], 'comment' => ['required', 'string', 'max:2000', 'regex:/\S/']]);
        $approve = $request->string('action')->toString() === 'approve';
        $action->decide($organization, $this->actor($request), $payslip, $approve, trim($request->string('comment')->toString()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payroll voucher · '.($approve ? 'Approved' : 'Returned')]);

        return back();
    }

    public function payVoucher(Request $request, Organization $organization, Payslip $payslip, ProcessVoucher $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        abort_unless($payslip->organization_id === $organization->id, 404);
        $request->validate(['paidOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['required', 'string', 'max:90']]);
        $action->pay($organization, $this->actor($request), $payslip, $request->string('paidOn')->toString(), trim($request->string('reference')->toString()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payroll voucher · Paid']);

        return back();
    }

    private function actor(Request $request): Membership
    {
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }
}
