<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Services\B4wAnnualPlans;
use Modules\Strategy\Services\PrepareB4wCompanyReview;
use Modules\Strategy\Services\PublishB4wCompany;

final class B4wCompanyIssueController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function review(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, PrepareB4wCompanyReview $prepare): JsonResponse
    {
        $manager = $this->manager($request, $organization, $authorization);
        if ($error = $this->verifyJson($request)) {
            return $error;
        }
        try {
            $input = Validator::make(['input' => $request->json()->all()], ['input' => ['required', 'array:year'], 'input.year' => ['required', 'integer', 'between:1900,9999']])->validate()['input'];
            $result = $prepare->handle($organization, $manager, (int) $plan, (int) $input['year']);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, self::HEADERS);
        }

        return response()->json($result, 200, self::HEADERS);
    }

    public function store(Request $request, Organization $organization, string $plan, B4wAnnualPlans $authorization, PublishB4wCompany $publish): JsonResponse
    {
        $manager = $this->manager($request, $organization, $authorization);
        if ($error = $this->verifyJson($request)) {
            return $error;
        }
        try {
            $input = Validator::make(['input' => $request->json()->all()], ['input' => ['required', 'array:token,reason'], 'input.token' => ['required', 'string', 'max:2048'], 'input.reason' => ['required', 'string', 'max:500']])->validate()['input'];
            $id = $publish->handleReviewed($organization, $manager, (int) $plan, $input['token'], $input['reason']);
        } catch (ValidationException $error) {
            return response()->json(['errors' => $error->errors()], 422, self::HEADERS);
        }

        return response()->json(['id' => $id], 201, self::HEADERS);
    }

    private function manager(Request $request, Organization $organization, B4wAnnualPlans $authorization): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 403);

        return $authorization->manager($organization, $actor);
    }

    private function verifyJson(Request $request): ?JsonResponse
    {
        if (! $request->isJson() || ! $request->expectsJson()) {
            return response()->json(['message' => __('Use the scorecard form.')], 406, self::HEADERS);
        }
        if (strlen($request->getContent()) > 8192) {
            return response()->json(['message' => __('The request is too large.')], 413, self::HEADERS);
        }

        return null;
    }
}
