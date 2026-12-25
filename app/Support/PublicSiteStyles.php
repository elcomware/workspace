<?php

namespace App\Support;

use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Vite as ViteFacade;

/** CSS for explicitly allowlisted initial pages, before Inertia hydration. */
final class PublicSiteStyles extends Vite
{
    /**
     * @return list<string>
     */
    public function urls(mixed $component): array
    {
        if (self::entry($component) === null || ViteFacade::isRunningHot()
            || ! is_file($this->manifestPath($this->buildDirectory))) {
            return [];
        }

        $directory = $this->buildDirectory;

        return array_map(
            fn (string $path): string => $this->assetPath($directory.'/'.$path),
            self::files($component, $this->manifest($directory)),
        );
    }

    /**
     * Dependencies first, then the route's own styles; mirrors Vite's JS
     * dynamic import stylesheet order. No dynamic imports or scripts.
     *
     * @param  array<string, mixed>  $manifest
     * @return list<string>
     */
    public static function files(mixed $component, array $manifest): array
    {
        $entry = self::entry($component);
        if ($entry === null) {
            return [];
        }
        $visited = [];
        $styles = [];

        // Laravel already emits the application entry's static styles.
        self::collect('resources/js/app.tsx', $manifest, $visited, $styles);
        $alreadyLinked = $styles;
        $styles = [];
        self::collect($entry, $manifest, $visited, $styles);

        return array_keys(array_diff_key($styles, $alreadyLinked));
    }

    private static function entry(mixed $component): ?string
    {
        if (! is_string($component)) {
            return null;
        }

        if (in_array($component, [
            'welcome', 'site/interior', 'site/offer', 'site/not-found', ...array_values(PublicSiteRoutes::TOOLS),
        ], true)) {
            return 'resources/js/pages/'.$component.'.tsx';
        }

        if ($component === 'dashboard/personal-desk') {
            return 'resources/js/pages/dashboard/personal-desk.tsx';
        }

        // These route-owned sheets were formerly eager staff-global CSS.
        // No arbitrary component-to-file mapping or dynamic imports.
        return match ($component) {
            'publishing/index' => 'Modules/Publishing/resources/js/Pages/publishing/index.tsx',
            'portal/home' => 'Modules/Portal/resources/js/Pages/portal/home.tsx',
            'portal/commerce-guest' => 'Modules/Portal/resources/js/Pages/portal/commerce-guest.tsx',
            'portal/commerce-review' => 'Modules/Portal/resources/js/Pages/portal/commerce-review.tsx',
            'portal/commerce-orders' => 'Modules/Portal/resources/js/Pages/portal/commerce-orders.tsx',
            'portal/project' => 'Modules/Portal/resources/js/Pages/portal/project.tsx',
            'sales/index' => 'Modules/Sales/resources/js/Pages/sales/index.tsx',
            'reporting/index' => 'Modules/Reporting/resources/js/Pages/reporting/index.tsx',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @param  array<string, true>  $visited
     * @param  array<string, true>  $styles
     */
    private static function collect(string $key, array $manifest, array &$visited, array &$styles): void
    {
        if (isset($visited[$key]) || ! is_array($chunk = $manifest[$key] ?? null)) {
            return;
        }
        $visited[$key] = true;

        $imports = $chunk['imports'] ?? [];
        foreach (is_array($imports) ? $imports : [] as $import) {
            if (is_string($import)) {
                self::collect($import, $manifest, $visited, $styles);
            }
        }

        $css = $chunk['css'] ?? [];
        foreach (is_array($css) ? $css : [] as $file) {
            if (is_string($file) && preg_match('#^assets/[A-Za-z0-9_.-]+\.css$#D', $file) === 1) {
                $styles[$file] = true;
            }
        }
    }
}
