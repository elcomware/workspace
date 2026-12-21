<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\AccountViewData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PreferencesController extends Controller
{
    public const array LOCALES = ['en-GB', 'en-US', 'fr-TG', 'fr-FR', 'pt-PT', 'ar-EG'];

    public function edit(Request $request, AccountViewData $account): Response
    {
        return Inertia::render('settings/appearance', [
            'account' => $account->forUser($request->user()),
            'locales' => self::LOCALES,
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updateLanguage(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in(config('app.available_locales', []))],
        ]);

        $request->user()->forceFill([
            'locale' => $validated['locale'] === 'fr' ? 'fr-TG' : 'en-GB',
        ])->save();

        return back(303);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', self::LOCALES)],
            'timezone' => ['required', 'string', 'timezone:all', 'max:64'],
            'time_format' => ['required', 'string', 'in:24,12'],
            'inbox_badge' => ['required', 'string', 'in:on,off'],
            'theme' => ['required', 'string', 'in:light,dark,system'],
        ]);

        $user = $request->user();
        $user->forceFill($validated)->save();

        Cookie::queue('appearance', $validated['theme'], 60 * 24 * 365, '/', null, false, false, false, 'Lax');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Preferences saved.')]);

        return back();
    }
}
