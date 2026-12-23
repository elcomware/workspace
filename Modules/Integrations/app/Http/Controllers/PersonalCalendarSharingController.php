<?php

namespace Modules\Integrations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Modules\Integrations\Services\Google\EnqueuePersonalCalendarOccurrence;
use Modules\Integrations\Services\Google\PersonalCalendarActivation;
use Modules\Integrations\Services\Google\PersonalCalendarSharingStatus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class PersonalCalendarSharingController
{
    private const HEADERS = ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer'];

    public function __construct(private readonly AccessControl $access, private readonly PersonalCalendarActivation $activation, private readonly EnqueuePersonalCalendarOccurrence $enqueue, private readonly PersonalCalendarSharingStatus $states) {}

    public function status(Request $request, Organization $organization): Response
    {
        try {
            $actor = $this->actor($request, $organization);
            abort_unless($request->expectsJson() && $request->isJson(), 406);
            abort_if(strlen($request->getContent()) > 8192, 413);
            $ids = $request->input('occurrences');
            abort_unless(is_array($ids) && array_is_list($ids) && count($ids) <= 25
                && array_diff(array_keys($request->all()), ['occurrences']) === [], 422);
            $seen = [];
            foreach ($ids as $id) {
                abort_unless(is_int($id) && $id > 0 && ! isset($seen[$id]), 422);
                $seen[$id] = true;
            }

            return response()->json($this->states->read($organization, $actor, $ids), 200, self::HEADERS);
        } catch (HttpExceptionInterface $failure) {
            return new Response('', $failure->getStatusCode(), self::HEADERS);
        } catch (Throwable) {
            return new Response('', 503, self::HEADERS);
        }
    }

    public function share(Request $request, Organization $organization, string $occurrence): Response
    {
        try {
            $this->activation->requireEnabled();
            $actor = $this->actor($request, $organization);
            abort_unless($request->expectsJson() && $request->isJson(), 406);
            abort_if(strlen($request->getContent()) > 1024, 413);
            $generation = $request->input('generation');
            $version = $request->input('version');
            abort_unless(is_int($generation) && $generation > 0 && is_int($version) && $version > 0
                && $request->input('confirmed') === true && array_diff(array_keys($request->all()), ['generation', 'version', 'confirmed']) === [], 422);
            $id = (int) $occurrence;
            try {
                $this->enqueue->enqueue($organization, $actor, $id, $version, $generation);
            } catch (HttpExceptionInterface $failure) {
                if ($failure->getStatusCode() !== 409) {
                    throw $failure;
                }

                return response()->json($this->states->read($organization, $actor, [$id]), 409, self::HEADERS);
            }

            return response()->json($this->states->read($organization, $actor, [$id]), 202, self::HEADERS);
        } catch (HttpExceptionInterface $failure) {
            return new Response('', $failure->getStatusCode(), self::HEADERS);
        } catch (Throwable) {
            return new Response('', 503, self::HEADERS);
        }
    }

    private function actor(Request $request, Organization $organization): User
    {
        $actor = $request->user();
        $member = $request->attributes->get('active_membership');
        abort_unless($actor instanceof User && $member instanceof Membership && $member->organization_id === $organization->id, 404);
        $fresh = User::query()->find($actor->id);
        abort_unless($fresh instanceof User && $this->access->activeMembership($fresh, $organization)?->id === $member->id, 404);

        return $fresh;
    }
}
