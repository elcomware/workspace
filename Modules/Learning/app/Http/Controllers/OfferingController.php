<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Services\OfferingWorkspace;
use Symfony\Component\HttpFoundation\Response;

final readonly class OfferingController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, OfferingWorkspace $workspace): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['root' => ['nullable', 'integer', 'min:1'], 'offering' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'], 'registrationPage' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $props = $workspace->load($organization, isset($valid['root']) ? (int) $valid['root'] : null, isset($valid['offering']) ? (int) $valid['offering'] : null, (int) ($valid['page'] ?? 1), (int) ($valid['registrationPage'] ?? 1));
        $response = Inertia::render('learning/offerings', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name]] + $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function store(Request $request, Organization $organization, CreateLearningOffering $create): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['release' => ['required', 'integer', 'min:1'], 'node' => ['required', 'integer', 'min:1'], 'locale' => ['required', 'string', 'max:24'], 'mode' => ['required', 'in:self_paced,cohort'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'], 'starts' => ['nullable', 'date_format:Y-m-d'], 'ends' => ['nullable', 'date_format:Y-m-d']]);
        $start = isset($valid['starts']) ? CarbonImmutable::parse($valid['starts'], 'UTC')->startOfDay() : null;
        $end = isset($valid['ends']) ? CarbonImmutable::parse($valid['ends'], 'UTC')->addDay()->startOfDay() : null;
        $offering = $create->handle($organization, $actor, (int) $valid['release'], (int) $valid['node'], $valid['locale'], $valid['mode'], isset($valid['capacity']) ? (int) $valid['capacity'] : null, $start, $end);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering->id]);
    }

    public function open(Request $request, Organization $organization, string $offering, OpenLearningOffering $open): RedirectResponse
    {
        $open->handle($organization, $this->actor($request, $organization), (int) $offering);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering]);
    }

    public function close(Request $request, Organization $organization, string $offering, OpenLearningOffering $open): RedirectResponse
    {
        $open->close($organization, $this->actor($request, $organization), (int) $offering);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering]);
    }

    public function decide(Request $request, Organization $organization, string $registration, DecideLearningRegistration $decide): RedirectResponse
    {
        $valid = $request->validate(['decision' => ['required', 'in:approve,reject'], 'reason' => ['nullable', 'string', 'max:500']]);
        $decide->handle($organization, $this->actor($request, $organization), (int) $registration, $valid['decision'], $valid['reason'] ?? null);

        return back();
    }

    public function changeGrant(Request $request, Organization $organization, string $grant, ChangeLearningGrant $change): RedirectResponse
    {
        $valid = $request->validate(['decision' => ['required', 'in:suspend,resume,revoke'], 'reason' => ['required', 'string', 'max:500']]);
        $change->handle($organization, $this->actor($request, $organization), (int) $grant, $valid['decision'], $valid['reason']);

        return back();
    }

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'learning.manage'), 403);
        $member = $this->access->activeMembership($user, $organization);
        abort_if($member === null, 403);

        return $member;
    }
}
