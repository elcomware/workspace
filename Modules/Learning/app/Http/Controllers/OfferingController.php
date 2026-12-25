<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Catalogue\TrainingPurchasePolicies;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Actions\ConfigurePaidLearningOffering;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\SetLearningCompletionPolicy;
use Modules\Learning\Actions\SetLearningFacilitator;
use Modules\Learning\Services\OfferingWorkspace;
use Modules\Learning\Services\PaidLearningSeats;
use Modules\Learning\Services\PaidSeatReviewWorkspace;
use Symfony\Component\HttpFoundation\Response;

final readonly class OfferingController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, OfferingWorkspace $workspace): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['root' => ['nullable', 'integer', 'min:1'], 'offering' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'], 'registrationPage' => ['nullable', 'integer', 'min:1', 'max:100'], 'registrationSearch' => ['nullable', 'string', 'max:100'], 'registrationStatus' => ['nullable', 'in:all,requested,approved,rejected'], 'registrationPerPage' => ['nullable', 'integer', 'in:10,20,50'], 'section' => ['nullable', 'in:participants,registration']]);
        $props = $workspace->load($organization, isset($valid['root']) ? (int) $valid['root'] : null, isset($valid['offering']) ? (int) $valid['offering'] : null, (int) ($valid['page'] ?? 1), (int) ($valid['registrationPage'] ?? 1), trim($valid['registrationSearch'] ?? ''), $valid['registrationStatus'] ?? 'all', (int) ($valid['registrationPerPage'] ?? 10));
        $response = Inertia::render('learning/offerings', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name], 'section' => $valid['section'] ?? 'participants'] + $props)->toResponse($request);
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

    public function facilitatorCandidates(Request $request, Organization $organization): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $query = DB::table('memberships as m')->join('users as u', 'm.user_id', 'u.id')->where('m.organization_id', $organization->id)->where('m.status', 'active');
        if (($valid['search'] ?? '') !== '') {
            $query->whereRaw('LOWER(u.name) LIKE ?', ['%'.mb_strtolower($valid['search']).'%']);
        }

        return response()->json(['rows' => $query->orderBy('u.name')->orderBy('m.id')->limit(20)->get(['m.id', 'u.name'])])->header('Cache-Control', 'private, no-store');
    }

    public function facilitator(Request $request, Organization $organization, string $offering, SetLearningFacilitator $set): RedirectResponse
    {
        $valid = $request->validate(['membership' => ['required', 'integer', 'min:1'], 'active' => ['required', 'boolean']]);
        $set->handle($organization, $this->actor($request, $organization), (int) $offering, (int) $valid['membership'], (bool) $valid['active']);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering, 'section' => 'registration']);
    }

    public function trainingPurchases(Request $request, Organization $organization, TrainingPurchasePolicies $purchases): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['search' => ['nullable', 'string', 'max:120']]);
        $rows = array_map(fn ($row) => ['code' => $row->offerCode, 'titleEn' => $row->titleEn, 'titleFr' => $row->titleFr, 'currency' => $row->currency, 'total' => $row->total, 'minorUnits' => $row->minorUnits], $purchases->options($organization->id, $valid['search'] ?? '', today()->toDateString()));

        return response()->json(['rows' => $rows])->header('Cache-Control', 'private, no-store');
    }

    public function paidSeats(Request $request, Organization $organization, string $offering, PaidSeatReviewWorkspace $workspace): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['seat' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $data = $workspace->load($organization, (int) $offering, isset($valid['seat']) ? (int) $valid['seat'] : null, (int) ($valid['page'] ?? 1));
        if ($request->expectsJson()) {
            return response()->json($data)->header('Cache-Control', 'private, no-store');
        }
        $response = Inertia::render('learning/paid-seats', ['organization' => ['id' => $organization->id, 'slug' => $organization->slug, 'name' => $organization->name]] + $data)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    public function decidePaidSeat(Request $request, Organization $organization, string $offering, string $seat, PaidLearningSeats $seats): Response
    {
        $actor = $this->actor($request, $organization);
        abort_unless(DB::table('learning_paid_seats')->where('organization_id', $organization->id)->where('offering_id', (int) $offering)->where('id', (int) $seat)->exists(), 404);
        try {
            $valid = Validator::make($request->only('revision', 'decision', 'reason'), ['revision' => ['required', 'integer', 'min:0'], 'decision' => ['required', 'in:promote,waitlist,refer_finance'], 'reason' => ['required', 'string', 'max:500']])->validate();
            $seats->decide($organization, $actor, (int) $seat, (int) $valid['revision'], $valid['decision'], $valid['reason']);
        } catch (ValidationException $e) {
            return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
        }

        return to_route('learning.offerings.paid-seats', ['organization' => $organization->slug, 'offering' => $offering, 'seat' => $seat]);
    }

    public function paidPolicy(Request $request, Organization $organization, string $offering, ConfigurePaidLearningOffering $configure): RedirectResponse
    {
        $valid = $request->validate(['code' => ['required', 'string', 'max:180'], 'currency' => ['required', 'string', 'size:3'], 'holdMinutes' => ['required', 'integer', 'min:5', 'max:10080'], 'accessDays' => ['nullable', 'integer', 'min:1', 'max:3660']]);
        $configure->handle($organization, $this->actor($request, $organization), (int) $offering, $valid['code'], $valid['currency'], (int) $valid['holdMinutes'], isset($valid['accessDays']) ? (int) $valid['accessDays'] : null);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering, 'section' => 'registration']);
    }

    public function completionPolicy(Request $request, Organization $organization, string $offering, SetLearningCompletionPolicy $set): RedirectResponse
    {
        $valid = $request->validate(['rule' => ['required', 'in:none,lessons,summative']]);
        $set->handle($organization, $this->actor($request, $organization), (int) $offering, $valid['rule']);

        return to_route('learning.offerings.index', ['organization' => $organization->slug, 'offering' => $offering, 'section' => 'registration']);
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
