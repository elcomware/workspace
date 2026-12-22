<?php

namespace Modules\Payroll\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payroll\Services\ReviewedDraftPayrollEstimates;
use Modules\Payroll\Services\ReviewedPayrollDiscovery;

final class ReviewedPayrollDiscoveryController
{
    public function __invoke(Request $request, Organization $organization, ReviewedDraftPayrollEstimates $estimates, ReviewedPayrollDiscovery $discovery): JsonResponse
    {
        $actor = $request->attributes->get('active_membership');
        $user = $request->user();
        abort_unless($actor instanceof Membership && $user instanceof User && $actor->user_id === $user->id, 403);
        $estimates->manager($organization, $actor, 'payroll.manage');
        $request->validate([
            'entity' => ['required', 'integer', 'min:1'],
            'assessment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'contract_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'after_contract' => ['sometimes', 'required', 'integer', 'min:1'],
            'after_parameter' => ['sometimes', 'required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_-]*$/D'],
            'before_employer' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        return response()->json($discovery->forEntity(
            $organization, $actor, $request->integer('entity'), $request->string('assessment_date')->toString(),
            $request->has('contract_id') ? $request->integer('contract_id') : null,
            $request->has('after_contract') ? $request->integer('after_contract') : null,
            $request->has('after_parameter') ? $request->string('after_parameter')->toString() : null,
            $request->has('before_employer') ? $request->integer('before_employer') : null,
        ), headers: ['Cache-Control' => 'private, no-store']);
    }
}
