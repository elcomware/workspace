<?php

namespace Modules\Catalogue\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Catalogue\PublicProductCategory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Catalogue\Actions\SaveOfferEntry;
use Modules\Catalogue\Models\Offer;
use Modules\Catalogue\Services\OfferEntries;

/** Offers & pricing editor (prototype office/CMS.tsx, view "offers"). */
final class OfferEntryController
{
    public function __construct(private readonly AccessControl $access) {}

    public function store(Request $request, Organization $organization, SaveOfferEntry $action): RedirectResponse
    {
        [$content, $mode] = $this->validated($request, $organization);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $offer = $action->handle($organization, $actor, null, $content, $mode);
        $this->toast($mode, $content);

        return redirect()->route('catalogue.index', ['organization' => $organization->slug, 'open' => $offer->id]);
    }

    public function update(Request $request, Organization $organization, Offer $offer, SaveOfferEntry $action): RedirectResponse
    {
        abort_unless($offer->organization_id === $organization->id, 404);
        [$content, $mode] = $this->validated($request, $organization);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $offer, $content, $mode);
        $this->toast($mode, $content);

        return redirect()->route('catalogue.index', ['organization' => $organization->slug, 'open' => $offer->id]);
    }

    /** @return array{0: array<string, mixed>, 1: 'draft'|'publish'|'hide'} */
    private function validated(Request $request, Organization $organization): array
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'catalogue.manage'), 403);

        $rules = [
            'action' => ['required', Rule::in(['draft', 'publish', 'hide'])],
            'content' => ['required', 'array'],
            'content.image' => ['required', Rule::in(OfferEntries::IMAGES)],
            'content.service' => ['required', Rule::in(OfferEntries::SERVICES)],
            'content.product_category' => ['nullable', Rule::in(PublicProductCategory::values())],
            'content.icon' => ['nullable', 'string', 'max:40'],
            'content.price' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
        ];
        foreach (OfferEntries::LANGS as $lang) {
            $rules["content.$lang"] = ['required', 'array'];
            $rules["content.$lang.title"] = ['nullable', 'string', 'max:180'];
            $rules["content.$lang.summary"] = ['nullable', 'string', 'max:600'];
            $rules["content.$lang.body"] = ['nullable', 'string', 'max:5000'];
            foreach (OfferEntries::SCOPE as $field) {
                $rules["content.$lang.$field"] = ['nullable', 'string', 'max:500'];
            }
        }
        $data = $request->validate($rules);
        $content = OfferEntries::normalise($data['content'], []);

        if ($data['action'] === 'publish') {
            foreach (OfferEntries::LANGS as $lang) {
                foreach (['title', 'summary', 'body'] as $field) {
                    if (trim($content[$lang][$field]) === '') {
                        throw ValidationException::withMessages(["content.$lang.$field" => 'Complete both languages before publishing.']);
                    }
                }
            }
            if ($content['price'] < 1) {
                throw ValidationException::withMessages(['content.price' => 'Enter a starting fee in whole FCFA.']);
            }
        }

        return [$content, $data['action']];
    }

    /** @param  array<string, mixed>  $content */
    private function toast(string $mode, array $content): void
    {
        $title = trim($content['en']['title'] ?: $content['fr']['title']) ?: 'Untitled';
        $outcome = match ($mode) {
            'publish' => 'Published',
            'hide' => 'Unpublished',
            default => 'Draft saved',
        };
        Inertia::flash('toast', ['type' => 'success', 'message' => $outcome.' · '.$title]);
    }
}
