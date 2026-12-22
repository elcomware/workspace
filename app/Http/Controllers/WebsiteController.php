<?php

namespace App\Http\Controllers;

use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\People\OpenVacancies;
use App\Contracts\People\PublicVacancy;
use App\Contracts\People\VacancyApplicant;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedMenuIcons;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Publishing\PublishedWebsite;
use App\Contracts\Sales\EnquiryIntake;
use App\Contracts\Sales\EnquirySubmissionConflict;
use App\Contracts\Sales\PublicEnquiry;
use App\Contracts\Sales\PublicEnquiryAttribution;
use App\Http\PublicEnquiryTracking;
use App\Models\Organization;
use App\Support\PublicSiteSeo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The public Elcomware website (prototype-v11 Astro site): home, editorial
 * pages, free tools, project brief and careers in English and French.
 */
final class WebsiteController
{
    /** Editorial records that have their own detail page. */
    private const DETAILS = [
        'services' => ['identity', 'technology', 'environment'],
        'work' => ['school', 'library', 'ngo', 'reception'],
        'insights' => ['brand-guide', 'handoffs', 'shared-desk'],
    ];

    /** Paths rendered by the editorial interior page. */
    private const INTERIOR = ['services', 'work', 'insights', 'about', 'products', 'sectors', 'privacy'];

    /** Paths that render a dedicated tool page. */
    private const TOOLS = [
        'concepts' => 'site/concepts', 'concepts/studio' => 'site/concepts', 'concepts/work' => 'site/concepts', 'concepts/institution' => 'site/concepts',
        'pricing' => 'site/pricing',
        'resources' => 'site/resources',
        'discover' => 'site/discover',
        'develop' => 'site/stage',
        'deploy' => 'site/stage',
        'letterhead' => 'site/letterhead',
        'contact' => 'site/contact',
        'careers' => 'site/careers',
        'page' => 'site/studio-page',
    ];

    public function __construct(private readonly OrganizationContactDetails $contacts) {}

    public function portal(Request $request, ClientLanding $landing): HttpResponse|Response
    {
        if (! $request->user()) {
            $request->session()->put('url.intended', url('/portal'));

            return self::login($request, true);
        }
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->guest(route('verification.notice'));
        }

        return Inertia::render('portal/home', [
            'projects' => $landing->projects((int) $request->user()->getAuthIdentifier()),
        ]);
    }

    public static function login(Request $request, bool $client = false): Response
    {
        $intended = parse_url((string) $request->session()->get('url.intended'), PHP_URL_PATH);
        if (! $client && $intended === '/portal') {
            $request->session()->forget('url.intended');
        }
        $client = $client || str_starts_with((string) $intended, '/portal/');

        return Inertia::render('auth/login', [
            'client' => $client,
            // Fixed WorkspaceDemoSeeder fixtures, never a directory of registered users.
            'demo' => app()->isProduction() ? null : [
                'presets' => $client ? ['Lomé Academy' => 'client@lome-academy.example'] : [
                    'Director' => 'test@example.com',
                    'Kofi' => 'kofi@elcomware.test',
                    'Nadia' => 'nadia@elcomware.test',
                ],
                'password' => 'password',
            ],
            'canResetPassword' => Features::enabled(Features::resetPasswords()),
            'canRegister' => config('workspace.public_registration') === true && Features::enabled(Features::registration()),
            'status' => $request->session()->get('status'),
        ]);
    }

    /** @return array{entries:list<PublishedEntry>} */
    public function feed(): array
    {
        $id = (int) Organization::where('slug', $this->organizationSlug())->value('id');

        return ['entries' => $id ? [...app(PublishedWebsite::class)->entries($id), ...app(PublishedOffers::class)->entries($id)] : []];
    }

    public function home(Request $request, string $lang = 'en'): Response
    {
        $id = (int) Organization::where('slug', $this->organizationSlug())->value('id');

        return Inertia::render('welcome', $this->props($lang, '') + [
            'homepage' => fn () => $id ? app(PublishedWebsite::class)->page($id, $lang, '') : null,
        ])->withViewData('publicSeo', PublicSiteSeo::page($lang, '', $request->has('layout-preview')));
    }

    public function show(Request $request, OpenVacancies $vacancies, string $lang, string $path): Response|HttpResponse
    {
        $path = trim($path, '/');

        $path = ['story' => 'about', 'showcases' => 'work', 'brief' => 'contact'][$path] ?? $path;
        if (isset(self::TOOLS[$path])) {
            $props = $this->props($lang, $path);

            if ($path === 'page') {
                $slug = $request->query('slug');
                $valid = is_string($slug) && preg_match('/^[a-z0-9_-]{1,120}$/iD', $slug) === 1;
                $article = $valid
                    ? app(PublishedWebsite::class)->page((int) Organization::where('slug', $this->organizationSlug())->value('id'), $lang, $slug)
                    : null;
                $preview = $request->has('layout-preview');
                $builder = Inertia::render(self::TOOLS[$path], $props + ['article' => $article])
                    ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $preview, $article?->publishedLanguages() ?? [], $valid ? $slug : null));

                // Real misses are not soft 404s. The same-origin builder frame
                // can still display a separately supplied draft via postMessage.
                return $article === null && ! $preview
                    ? $builder->toResponse($request)->setStatusCode(404)
                    : $builder;
            }
            if ($path === 'careers') {
                $props['vacancies'] = array_map(
                    static fn (PublicVacancy $vacancy): array => [
                        'id' => (string) $vacancy->id,
                        'title' => $vacancy->title,
                        'unit' => $vacancy->unit,
                        'location' => $vacancy->location,
                        'closing' => $vacancy->closing ?? '',
                        'description' => $vacancy->description,
                        'stages' => $vacancy->stages,
                        'criteria' => $vacancy->criteria,
                        'status' => 'Published',
                    ],
                    $vacancies->published($this->organizationSlug()),
                );
            }

            return Inertia::render(self::TOOLS[$path], $props)
                ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
        }

        [$section, $slug] = array_pad(explode('/', $path, 2), 2, null);

        if (in_array($path, self::INTERIOR, true)
            || ($slug !== null && in_array($slug, self::DETAILS[$section] ?? [], true))) {
            return Inertia::render('site/interior', $this->props($lang, $path))
                ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
        }

        return $this->missing($lang);
    }

    public function sitemap(): HttpResponse
    {
        $origin = PublicSiteSeo::origin();
        abort_if($origin === null, 503);

        $paths = ['', ...self::INTERIOR, ...array_diff(array_keys(self::TOOLS), ['page'])];
        foreach (self::DETAILS as $section => $slugs) {
            foreach ($slugs as $slug) {
                $paths[] = $section.'/'.$slug;
            }
        }

        $urls = [];
        foreach ($paths as $path) {
            foreach (PublicSiteSeo::LANGUAGES as $language) {
                $urls[] = $origin.PublicSiteSeo::path($language, $path);
            }
        }

        return response()->view('site.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function missing(string $lang = 'en'): HttpResponse
    {
        if (request()->user() && request()->is('work', 'work/*', 'dashboard', 'dashboard/*', 'settings', 'settings/*')) {
            return Inertia::render('workspace/not-found')->toResponse(request())->setStatusCode(404);
        }

        return Inertia::render('site/not-found', $this->props($lang, '404'))
            ->withViewData('publicSeo', new PublicSiteSeo($lang))
            ->toResponse(request())
            ->setStatusCode(404);
    }

    public function brief(Request $request, EnquiryIntake $intake, string $lang): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid:4'],
            'name' => ['required', 'string', 'max:160'],
            'contact' => ['required', 'string', 'max:254'],
            'preferred' => ['nullable', 'string', 'in:email,phone,whatsapp'],
            'organisation' => ['nullable', 'string', 'max:160'],
            'service' => ['nullable', 'string', 'max:80'],
            'goal' => ['nullable', 'string', 'max:80'],
            'objective' => ['required', 'string', 'max:5000'],
            'timeframe' => ['nullable', 'string', 'max:80'],
            'budget' => ['nullable', 'string', 'max:80'],
            'offerIds' => ['nullable', 'array', 'list', 'max:20'],
            'offerIds.*' => ['string', 'max:80'],
        ]);
        $channel = $data['preferred'] ?? 'email';
        $byEmail = $channel === 'email';
        if ($byEmail) {
            $request->validate(['contact' => ['email']]);
        } else {
            $request->validate(['contact' => ['max:32', 'regex:/^\+?[0-9][0-9 ().-]{4,31}$/D']]);
        }

        $referrer = PublicEnquiryTracking::origin($request->input('referrerOrigin', $request->headers->get('referer')));
        if ($referrer === PublicEnquiryTracking::origin($request->getSchemeAndHttpHost())) {
            $referrer = null;
        }
        $campaign = $request->input('campaignCode');
        $tracking = new PublicEnquiryAttribution(
            language: $lang,
            page: 'contact',
            sourcePage: self::knownBriefSource($request->input('sourcePage')),
            campaignCode: is_string($campaign) && strlen($campaign) === 36 && Str::isUuid($campaign, 4) ? strtolower($campaign) : null,
            utmSource: PublicEnquiryTracking::token($request->input('utmSource')),
            utmMedium: PublicEnquiryTracking::token($request->input('utmMedium')),
            utmCampaign: PublicEnquiryTracking::token($request->input('utmCampaign')),
            referrerOrigin: $referrer,
        );

        try {
            $received = $intake->receive($this->organizationSlug(), new PublicEnquiry(
                sender: $data['name'],
                email: $byEmail ? $data['contact'] : '',
                needs: $data['objective'],
                details: array_filter([
                    'service' => $data['service'] ?? '',
                    'goal' => $data['goal'] ?? '',
                    'timeframe' => $data['timeframe'] ?? '',
                    'budget' => $data['budget'] ?? '',
                ], static fn (string $value): bool => $value !== ''),
                organisation: $data['organisation'] ?? null,
                phone: $byEmail ? null : $data['contact'],
                channel: $channel,
                attribution: $tracking,
                offerIds: $data['offerIds'] ?? [],
                requestId: isset($data['id']) ? strtolower($data['id']) : null,
            ));
        } catch (EnquirySubmissionConflict) {
            return response()->json(['received' => false], 409)->header('Cache-Control', 'no-store');
        }

        if ($received === null) {
            return response()->json(['received' => false], 503)->header('Cache-Control', 'no-store');
        }

        return response()->json(['received' => true], 201)->header('Cache-Control', 'no-store');
    }

    private static function knownBriefSource(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 64) {
            return null;
        }
        if ($value === 'home' || in_array($value, self::INTERIOR, true) || (isset(self::TOOLS[$value]) && $value !== 'page')) {
            return $value;
        }
        [$section, $slug] = array_pad(explode('/', $value, 2), 2, null);

        return $slug !== null && in_array($slug, self::DETAILS[$section] ?? [], true) ? $value : null;
    }

    public function apply(Request $request, OpenVacancies $vacancies, string $lang): JsonResponse
    {
        $data = $request->validate([
            'job' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:254'],
            'phone' => ['nullable', 'string', 'max:32'],
            'note' => ['required', 'string', 'max:1800'],
            'reference' => ['nullable', 'string', 'max:250'],
        ]);

        $accepted = $vacancies->apply($this->organizationSlug(), (int) $data['job'], new VacancyApplicant(
            name: $data['name'],
            email: $data['email'],
            phone: $data['phone'] ?? null,
            experience: $data['note'],
            portfolio: $data['reference'] ?? null,
        ));

        return response()->json(['ok' => $accepted], $accepted ? 201 : 422);
    }

    /**
     * @return array<string, mixed>
     */
    private function props(string $lang, string $path): array
    {
        return [
            'lang' => $lang === 'fr' ? 'fr' : 'en',
            'path' => $path,
            'contact' => $this->contact(),
            'menuIcons' => fn () => app(PublishedMenuIcons::class)->forSite((int) Organization::where('slug', $this->organizationSlug())->value('id')),
            'signedIn' => auth()->check(),
            'entries' => fn () => $this->feed()['entries'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function contact(): ?array
    {
        $organization = Organization::query()->where('slug', $this->organizationSlug())->first();
        $details = $organization instanceof Organization ? $this->contacts->published($organization->id) : null;

        return $details === null ? null : get_object_vars($details);
    }

    private function organizationSlug(): string
    {
        $slug = config('app.public_site_organization', 'elcomware-studio');

        return is_string($slug) ? $slug : 'elcomware-studio';
    }
}
