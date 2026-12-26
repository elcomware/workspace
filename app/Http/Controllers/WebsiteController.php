<?php

namespace App\Http\Controllers;

use App\Contracts\Access\OrganizationContactDetails;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\People\OpenVacancies;
use App\Contracts\People\PublicVacancy;
use App\Contracts\People\VacancyApplicant;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Portal\ClientPortalHighlights;
use App\Contracts\Publishing\PublishedEditorialState;
use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Publishing\PublishedPage;
use App\Contracts\Publishing\PublishedSiteMenu;
use App\Contracts\Publishing\PublishedWebsite;
use App\Contracts\Sales\EnquiryIntake;
use App\Contracts\Sales\EnquirySubmissionConflict;
use App\Contracts\Sales\FixedRequestReference;
use App\Contracts\Sales\FixedRequestUnavailable;
use App\Contracts\Sales\PublicEnquiry;
use App\Contracts\Sales\PublicEnquiryAttribution;
use App\Http\PublicEnquiryTracking;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCatalogue;
use App\Support\PublicCommerce;
use App\Support\PublicEditorialRoute;
use App\Support\PublicFixedRequest;
use App\Support\PublicOfferRoute;
use App\Support\PublicSiteRoutes;
use App\Support\PublicSiteSeo;
use App\Support\PublicSiteSocialImage;
use App\Support\PublicSiteTranslations;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The public Elcomware website (prototype-v11 Astro site): home, editorial
 * pages, free tools, project brief and careers in English and French.
 */
final class WebsiteController
{
    public function __construct(private readonly OrganizationContactDetails $contacts) {}

    public function portal(Request $request, ClientLanding $landing, ClientLearning $learning, ClientPortalHighlights $highlights): HttpResponse|Response
    {
        if (! $request->user()) {
            $request->session()->put('url.intended', url('/portal'));

            return self::login($request, true);
        }
        if (! $request->user()->hasVerifiedEmail()) {
            return redirect()->guest(route('verification.notice'));
        }

        $user = $request->user();
        $projects = $landing->projects((int) $user->getAuthIdentifier());
        $ordersUrl = PublicCommerce::ordersUrl($user);
        $rows = $learning->page($user, 1)['rows'];
        $response = Inertia::render('portal/home', [
            'projects' => $projects,
            'commerceOrdersUrl' => $ordersUrl,
            'learning' => array_slice($rows, 0, 3),
            'highlights' => $highlights->forUser($user, $projects, $rows, $ordersUrl),
        ])->toResponse($request);
        $response->headers->add(['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);

        return $response;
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

    public function home(Request $request, string $lang = 'en'): Response|HttpResponse
    {
        $apex = $request->getPathInfo() === '/' && ! $request->has('layout-preview');
        if ($apex) {
            $user = $request->user();
            $preferred = $user instanceof User ? strtolower(explode('-', str_replace('_', '-', $user->locale))[0]) : null;
            $lang = in_array($preferred, PublicSiteSeo::LANGUAGES, true)
                ? $preferred
                : ($request->getPreferredLanguage(PublicSiteSeo::LANGUAGES) ?? 'en');

            // The interim Worker permanently redirected /en to the apex.
            // French visitors can redirect immediately. Keep English apex
            // compatible until the opt-in reversible redirect is approved.
            if ($lang !== 'en' || config('workspace.public_apex_redirect') === true) {
                $query = $request->getQueryString();

                return new RedirectResponse(PublicSiteSeo::path($lang, '').($query === null || $query === '' ? '' : '?'.$query), 302, [
                    'Cache-Control' => 'no-store',
                    'Vary' => 'Accept-Language',
                ]);
            }
        }

        $id = (int) Organization::where('slug', $this->organizationSlug())->value('id');

        $states = app(PublishedEditorialState::class)->forOrganization($id);
        $page = Inertia::render('welcome', $this->props($lang, '') + [
            'homepage' => fn () => $id ? app(PublishedWebsite::class)->page($id, $lang, '') : null,
            'editorialState' => ['home' => $states['home'][$lang], 'story' => $states['story'][$lang]],
            'previewRequest' => $request->has('layout-preview'),
        ])->withViewData('publicSeo', PublicSiteSeo::page($lang, '', $request->has('layout-preview'), $this->availableEditorialLanguages($states['home'])));
        if (! $apex) {
            return $page;
        }

        $response = $page->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->setVary('Accept-Language', false);

        return $response;
    }

    public function show(Request $request, OpenVacancies $vacancies, string $lang, string $path): Response|HttpResponse
    {
        $path = trim($path, '/');

        $path = ['story' => 'about', 'showcases' => 'work', 'brief' => 'contact'][$path] ?? $path;

        if ($path === 'products') {
            $entries = $this->feed()['entries'];

            return Inertia::render('site/products', array_replace($this->props($lang, $path), [
                'catalogue' => PublicCatalogue::entries($entries, $lang),
                'entries' => $this->entriesForLanguage($entries, $lang),
            ]))->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
        }

        if ($path === 'privacy') {
            // The existing built-in privacy page remains the safe fallback.
            // A published Pages-builder page at /privacy supplies the owner's policy.
            $policy = $this->publishedPrivacyPolicy($lang);
            if ($policy !== null) {
                return Inertia::render('site/studio-page', $this->props($lang, $path) + ['article' => $policy])
                    ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
            }
        }
        if (isset(PublicSiteRoutes::TOOLS[$path])) {
            $props = $this->props($lang, $path);

            if ($path === 'page') {
                $slug = $request->query('slug');
                $valid = is_string($slug) && preg_match('/^[a-z0-9_-]{1,120}$/iD', $slug) === 1;
                $article = $valid
                    ? app(PublishedWebsite::class)->page((int) Organization::where('slug', $this->organizationSlug())->value('id'), $lang, $slug)
                    : null;
                $preview = $request->has('layout-preview');
                if ($slug === 'privacy' && $article !== null && ! $preview) {
                    return new RedirectResponse(PublicSiteSeo::path($lang, 'privacy'), 302);
                }
                $builder = Inertia::render(PublicSiteRoutes::TOOLS[$path], $props + ['article' => $article])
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
                        'standardStages' => $vacancy->standardStages,
                        'criteria' => $vacancy->criteria,
                        'status' => 'Published',
                    ],
                    $vacancies->published($this->organizationSlug()),
                );
            }

            return Inertia::render(PublicSiteRoutes::TOOLS[$path], $props)
                ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
        }

        [$section, $slug] = array_pad(explode('/', $path, 2), 2, null);

        if ($section === 'offers' && $slug !== null) {
            if (preg_match('~^([a-zA-Z0-9-]{1,48})/request$~D', $slug, $match) === 1) {
                return $this->fixedRequestPage($request, $lang, $match[1]);
            }

            return $this->offer($request, $lang, $slug);
        }

        if (PublicEditorialRoute::recognizes($section, $slug)) {
            $canonical = in_array($section, ['journal', 'articles'], true) ? 'insights/'.$slug : $path;
            $entries = $this->feed()['entries'];
            $index = PublicEditorialRoute::index($entries);
            $current = PublicEditorialRoute::find($index, $lang, $canonical);
            if ($current !== null) {
                if ($canonical !== $path) {
                    $query = $request->getQueryString();

                    return new RedirectResponse(PublicSiteSeo::path($lang, $canonical).($query ? '?'.$query : ''), 301);
                }

                return Inertia::render('site/interior', array_replace($this->props($lang, $canonical), [
                    'entries' => $this->entriesForLanguage($entries, $lang),
                    'editorialDetail' => $current,
                    'publicSocialImage' => fn () => PublicSiteSocialImage::url($current, $lang),
                ]))->withViewData('publicSeo', PublicSiteSeo::editorial($lang, PublicEditorialRoute::availablePaths($current, $index), $request->has('layout-preview')));
            }
            // An unconfigured, empty application retains its bootstrap routes;
            // a configured public organization never advertises a missing publication.
            if (Organization::where('slug', $this->organizationSlug())->exists()
                || ! in_array($slug, PublicSiteRoutes::DETAILS[$section] ?? [], true)) {
                return $this->missing($lang, $entries);
            }
        }

        if ($path === 'about') {
            $id = (int) Organization::where('slug', $this->organizationSlug())->value('id');
            $states = app(PublishedEditorialState::class)->forOrganization($id);

            return Inertia::render('site/interior', $this->props($lang, $path) + [
                'editorialState' => ['home' => $states['home'][$lang], 'story' => $states['story'][$lang]],
            ])->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview'), $this->availableEditorialLanguages($states['story'])));
        }

        if (in_array($path, PublicSiteRoutes::INTERIOR, true)
            || ($slug !== null && in_array($slug, PublicSiteRoutes::DETAILS[$section] ?? [], true))) {
            return Inertia::render('site/interior', $this->props($lang, $path))
                ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview')));
        }

        return $this->missing($lang);
    }

    /** Return only the current locale's published policy. Nothing from draft revisions is exposed. */
    private function publishedPrivacyPolicy(string $lang): ?PublishedPage
    {
        $organizationId = (int) Organization::where('slug', $this->organizationSlug())->value('id');
        $policy = $organizationId ? app(PublishedWebsite::class)->page($organizationId, $lang, 'privacy') : null;

        return $policy !== null && in_array($lang, $policy->publishedLanguages(), true) ? $policy : null;
    }

    /** Fetched only when a visitor opens privacy preferences. */
    public function privacySummary(string $lang): JsonResponse
    {
        $policy = $this->publishedPrivacyPolicy($lang);

        return response()->json($policy === null ? null : [
            'title' => $policy->title,
            'description' => $policy->description,
        ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex');
    }

    private function offer(Request $request, string $lang, string $slug): Response|HttpResponse
    {
        if (! PublicOfferRoute::validId($slug)) {
            return $this->missing($lang);
        }
        // SiteLayout already needs this authoritative public feed. Reuse the same
        // result for detail lookup instead of fetching the catalogue twice.
        $entries = $this->feed()['entries'];
        $entry = PublicOfferRoute::find($entries, $slug);
        if ($entry === null) {
            return $this->missing($lang, $entries);
        }
        $languages = PublicOfferRoute::languages($entry);
        $offer = PublicCatalogue::present($entry, $lang);
        if ($offer === null) {
            return $this->missing($lang, $entries);
        }
        $path = 'offers/'.$slug;

        $review = $this->fixedRequestProjection($entry, $lang);
        $digitalReview = PublicCommerce::reviewUrl($slug);
        $page = Inertia::render('site/offer', array_replace($this->props($lang, $path), ['offer' => $offer, 'fixedRequest' => $review, 'purchaseReviewUrl' => $digitalReview, 'entries' => $this->entriesForLanguage($entries, $lang), 'publicSocialImage' => fn () => PublicSiteSocialImage::url($entry, $lang)]))
            ->withViewData('publicSeo', PublicSiteSeo::page($lang, $path, $request->has('layout-preview'), $languages));
        if ($review === null && $digitalReview === null) {
            return $page;
        }
        $response = $page->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /** @return array<string, int|string|null>|null */
    private function fixedRequestProjection(PublishedEntry $entry, string $lang): ?array
    {
        $organization = Organization::query()->where('slug', $this->organizationSlug())->first(['id', 'currency']);
        if ($organization === null) {
            return null;
        }
        $policy = app(PurchasableOffers::class)->find($organization->id, $entry->id, $organization->currency, now()->toDateString());
        if ($policy === null || ! PublicFixedRequest::eligible($policy)
            || $policy->organizationId !== $organization->id || $policy->offerId !== $entry->catalogueId() || $policy->offerCode !== $entry->id) {
            return null;
        }

        return PublicFixedRequest::present($policy, $lang, app(Encrypter::class));
    }

    private function fixedRequestPage(Request $request, string $lang, string $code): HttpResponse
    {
        $entries = $this->feed()['entries'];
        $entry = PublicOfferRoute::find($entries, $code);
        $offer = $entry === null ? null : PublicCatalogue::present($entry, $lang);
        $review = $entry === null || $offer === null ? null : $this->fixedRequestProjection($entry, $lang);
        if ($review === null) {
            return $this->missing($lang, $entries);
        }

        $response = Inertia::render('site/offer-request', array_replace($this->props($lang, 'offers/'.$code.'/request'), [
            'offer' => $offer, 'fixedRequest' => $review, 'entries' => $this->entriesForLanguage($entries, $lang),
        ]))->withViewData('publicSeo', new PublicSiteSeo($lang))->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function submitFixedRequest(Request $request, EnquiryIntake $intake, string $lang, string $code): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'uuid:4'],
            'version' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
            'name' => ['required', 'string', 'max:160'],
            'contact' => ['required', 'email', 'max:254'],
            'organisation' => ['nullable', 'string', 'max:160'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'reviewed' => ['required', 'accepted'],
        ]);

        try {
            $received = $intake->receive($this->organizationSlug(), new PublicEnquiry(
                sender: $data['name'],
                email: $data['contact'],
                needs: $data['objective'] ?? __('Fixed-scope service request'),
                organisation: $data['organisation'] ?? null,
                attribution: $this->briefTracking($request, $lang, $code),
                offerIds: [$code],
                requestId: strtolower($data['id']),
                fixedRequest: new FixedRequestReference($code, $data['version'], $lang),
            ));
        } catch (FixedRequestUnavailable) {
            return response()->json(['received' => false, 'reason' => 'offer_changed'], 409)->header('Cache-Control', 'no-store');
        } catch (EnquirySubmissionConflict) {
            return response()->json(['received' => false], 409)->header('Cache-Control', 'no-store');
        }

        return response()->json(['received' => $received !== null], $received === null ? 503 : 201)->header('Cache-Control', 'no-store');
    }

    public function sitemap(): HttpResponse
    {
        $origin = PublicSiteSeo::origin();
        abort_if($origin === null, 503);

        $paths = ['', ...PublicSiteRoutes::INTERIOR, ...array_diff(array_keys(PublicSiteRoutes::TOOLS), ['page'])];
        $organizationId = (int) Organization::where('slug', $this->organizationSlug())->value('id');
        if (! $organizationId) {
            foreach (PublicSiteRoutes::DETAILS as $section => $slugs) {
                foreach ($slugs as $slug) {
                    $paths[] = $section.'/'.$slug;
                }
            }
        }

        $states = app(PublishedEditorialState::class)->forOrganization($organizationId);
        $urls = [];
        foreach ($paths as $path) {
            $kind = match ($path) {
                '' => 'home', 'about' => 'story', default => null
            };
            $languages = $kind === null ? PublicSiteSeo::LANGUAGES : $this->availableEditorialLanguages($states[$kind]);
            foreach ($languages as $language) {
                $urls[] = $origin.PublicSiteSeo::path($language, $path);
            }
        }

        if ($organizationId) {
            $editorial = app(PublishedWebsite::class)->entries($organizationId);
            $index = PublicEditorialRoute::index($editorial);
            foreach ($editorial as $entry) {
                foreach (PublicEditorialRoute::availablePaths($entry, $index) as $language => $path) {
                    $urls[] = $origin.PublicSiteSeo::path($language, $path);
                }
            }
            foreach (app(PublishedWebsite::class)->sitemapPages($organizationId) as $published) {
                // The privacy policy has the established localized canonical address.
                if ($published['slug'] === 'privacy') {
                    continue;
                }
                $canonical = PublicSiteSeo::page($published['language'], 'page', false, [$published['language']], $published['slug'])->canonical;
                if ($canonical !== null) {
                    $urls[] = $canonical;
                }
            }
            foreach (PublicOfferRoute::published(app(PublishedOffers::class)->entries($organizationId)) as $offer) {
                foreach (PublicOfferRoute::languages($offer) as $language) {
                    $urls[] = $origin.PublicSiteSeo::path($language, 'offers/'.$offer->id);
                }
            }
        }

        return response()->view('site.sitemap', ['urls' => array_values(array_unique($urls))], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** @param list<PublishedEntry>|null $entries */
    public function missing(string $lang = 'en', ?array $entries = null): HttpResponse
    {
        if (request()->user() && request()->is('work', 'work/*', 'dashboard', 'dashboard/*', 'settings', 'settings/*')) {
            return Inertia::render('workspace/not-found')->toResponse(request())->setStatusCode(404);
        }

        $props = $this->props($lang, '404');
        if ($entries !== null) {
            $props['entries'] = $this->entriesForLanguage($entries, $lang);
        }

        return Inertia::render('site/not-found', $props)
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

        $tracking = $this->briefTracking($request, $lang);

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

    private function briefTracking(Request $request, string $lang, ?string $fixedCode = null): PublicEnquiryAttribution
    {
        $referrer = PublicEnquiryTracking::origin($request->input('referrerOrigin', $request->headers->get('referer')));
        if ($referrer === PublicEnquiryTracking::origin($request->getSchemeAndHttpHost())) {
            $referrer = null;
        }
        $campaign = $request->input('campaignCode');
        $sourcePage = $fixedCode === null ? PublicSiteRoutes::candidateBriefSource($request->input('sourcePage')) : 'offers/'.$fixedCode;
        $sourceLanguage = $fixedCode === null ? $request->input('sourceLanguage') : $lang;

        return new PublicEnquiryAttribution(
            language: $lang,
            page: 'contact',
            sourcePage: $sourcePage,
            campaignCode: is_string($campaign) && strlen($campaign) === 36 && Str::isUuid($campaign, 4) ? strtolower($campaign) : null,
            utmSource: PublicEnquiryTracking::token($request->input('utmSource')),
            utmMedium: PublicEnquiryTracking::token($request->input('utmMedium')),
            utmCampaign: PublicEnquiryTracking::token($request->input('utmCampaign')),
            referrerOrigin: $referrer,
            sourceLanguage: PublicSiteRoutes::offerAlias($sourcePage) !== null
                ? (is_string($sourceLanguage) && in_array($sourceLanguage, PublicSiteSeo::LANGUAGES, true) ? $sourceLanguage : null)
                : null,
        );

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
        $locale = $lang === 'fr' ? 'fr' : 'en';

        $resolved = null;
        $entries = function () use ($lang, &$resolved): array {
            return $resolved ??= $this->entriesForLanguage($this->feed()['entries'], $lang);
        };

        return [
            'lang' => $locale,
            'locale' => $locale,
            'translations' => Inertia::once(fn () => PublicSiteTranslations::forLocale($locale))
                ->as(PublicSiteTranslations::version($locale)),
            'path' => $path,
            'contact' => $this->contact(),
            'menus' => fn () => app(PublishedSiteMenu::class)->forSite((int) Organization::where('slug', $this->organizationSlug())->value('id'), $this->organizationSlug(), $locale),
            'signedIn' => auth()->check(),
            'entries' => $entries,
            'publicSocialImage' => function () use ($path, $entries, $lang): ?string {
                $kind = match ($path) {
                    '' => 'home',
                    'about' => 'story',
                    default => null,
                };
                if ($kind !== null) {
                    foreach ($entries() as $entry) {
                        if ($entry->kind === $kind) {
                            return PublicSiteSocialImage::url($entry, $lang);
                        }
                    }
                }

                return PublicSiteSocialImage::url();
            },
        ];
    }

    /**
     * @param  array<string,string>  $states
     * @return list<string>
     */
    private function availableEditorialLanguages(array $states): array
    {
        return array_values(array_filter(PublicSiteSeo::LANGUAGES, static fn (string $language): bool => ($states[$language] ?? 'unavailable') !== 'unavailable'));
    }

    /**
     * A bilingual feed can contain a record with only one published route.
     * Never replace authored language fallbacks with an empty counterpart.
     *
     * @param  list<PublishedEntry>  $entries
     * @return list<PublishedEntry>
     */
    private function entriesForLanguage(array $entries, string $lang): array
    {
        $language = $lang === 'fr' ? 'fr' : 'en';

        return array_values(array_filter($entries, static function (PublishedEntry $entry) use ($language): bool {
            $title = $entry->published[$language]['title'] ?? null;

            return is_string($title) && trim($title) !== '';
        }));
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
