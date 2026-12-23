<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Integrations\Services\Google\EnqueuePersonalCalendarProvision;
use Modules\Integrations\Services\Google\PersonalCalendarActivation;
use Modules\Integrations\Services\Google\PersonalCalendarConnectionStatus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class PersonalCalendarProvisionController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(private readonly AccessControl $access, private readonly PersonalCalendarActivation $activation, private readonly EnqueuePersonalCalendarProvision $enqueue, private readonly PersonalCalendarConnectionStatus $status) {}

    public function __invoke(Request $request, Organization $organization): Response
    {
        try {
            $this->activation->requireEnabled();
            $actor = $request->user();
            $member = $request->attributes->get('active_membership');
            abort_unless($actor instanceof User && $member instanceof Membership && $member->organization_id === $organization->id, 404);
            $fresh = User::query()->find($actor->id);
            abort_unless($fresh instanceof User && $this->access->activeMembership($fresh, $organization)?->id === $member->id, 404);
            abort_unless($request->expectsJson() && $request->isJson(), 406);
            abort_if(strlen($request->getContent()) > 1024, 413);
            $generation = $request->input('generation');
            abort_unless(is_int($generation) && $generation > 0 && $request->input('confirmed') === true
                && array_diff(array_keys($request->all()), ['generation', 'confirmed']) === [], 422);
            try {
                $this->enqueue->enqueue($organization, $fresh, $generation);
            } catch (HttpExceptionInterface $failure) {
                if ($failure->getStatusCode() !== 409) {
                    throw $failure;
                }

                return response()->json($this->status->read($organization, $fresh), 409, self::HEADERS);
            }

            return response()->json($this->status->read($organization, $fresh), 202, self::HEADERS);
        } catch (HttpExceptionInterface $failure) {
            return new Response('', $failure->getStatusCode(), self::HEADERS);
        } catch (Throwable) {
            return new Response('', 503, self::HEADERS);
        }
    }
}
