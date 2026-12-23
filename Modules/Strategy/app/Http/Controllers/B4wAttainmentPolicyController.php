<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Services\B4wAnnualPlans;
use Modules\Strategy\Services\ReviseB4wAttainmentPolicy;

final class B4wAttainmentPolicyController
{
    public function __invoke(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, ReviseB4wAttainmentPolicy $revise): JsonResponse
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);
        $actor = $authorization->manager($organization, $actor);
        $headers = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];
        if (! $request->isJson() || ! $request->expectsJson()) {
            return response()->json(['message' => __('Use the scorecard form.')], 406, $headers);
        }
        if (strlen($request->getContent()) > 8192) {
            return response()->json(['message' => __('The request is too large.')], 413, $headers);
        }
        try {
            $input = Validator::make(['input' => $request->json()->all()], [
                'input' => ['required', 'array:year,expected,thresholds,reason'],
                'input.year' => ['required', 'integer', 'between:1900,9999'],
                'input.expected' => ['required', 'integer', 'min:1'],
                'input.thresholds' => ['required', 'array', 'list', 'size:4'],
                'input.thresholds.*' => ['required', 'string', 'max:6'],
                'input.reason' => ['required', 'string', 'max:500'],
            ])->validate()['input'];
            $id = $revise->handle($organization, $actor, (int) $plan, (int) $input['year'], (int) $input['expected'], $input['thresholds'], $input['reason']);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, $headers);
        }

        return response()->json(['id' => $id], 201, $headers);
    }
}
