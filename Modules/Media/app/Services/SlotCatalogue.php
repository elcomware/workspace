<?php

namespace Modules\Media\Services;

/**
 * The stable keys the product reads, what each one accepts, and the file that
 * fills it by default. One definition list drives the "Used as" control, the
 * seeder's default assignments and media:doctor's required-slot check.
 */
final class SlotCatalogue
{
    /** Downloads on the public resources page: id => format of the file. */
    public const array DOWNLOADS = [
        'letterhead' => 'docx',
        'letterhead-guide' => 'pdf',
        'identity-profile' => 'docx',
        'launch-check' => 'pdf',
        'workflow-plan' => 'pdf',
    ];

    public const array LOCALES = ['en', 'fr', 'ar'];

    /** Website images with their original file in the library. */
    public const array IMAGES = [
        'atelier' => 'atelier.webp',
        'console' => 'console.webp',
        'kit' => 'kit.webp',
        'studio' => 'studio-1536.webp',
        'identity' => 'identity-1536.webp',
        'environment' => 'environment-1536.webp',
        'school' => 'school-1536.webp',
        'technology' => 'technology-1536.webp',
    ];

    /**
     * @return array<string, array{label: string, group: string, kind: string, required: bool, default: string|null}>
     */
    public function definitions(): array
    {
        $defs = [
            'brand.logo.horizontal' => $this->def('Logo, horizontal', 'Brand', 'image', 'elcomware-logo-horizontal-color-dark-text.svg'),
            'brand.logo.horizontal.inverse' => $this->def('Logo, horizontal, for dark backgrounds', 'Brand', 'image', 'elcomware-logo-horizontal-color-white-text.svg'),
            'brand.mark' => $this->def('Mark', 'Brand', 'image', 'elcomware-mark-color.svg'),
            'brand.mark.inverse' => $this->def('Mark, for dark backgrounds', 'Brand', 'image', 'elcomware-mark-inverse-white.svg'),
            'brand.app_icon' => $this->def('App icon', 'Brand', 'image', 'elcomware-app-icon-dark-128.png'),
            'brand.echo' => $this->def('Echo pattern', 'Brand', 'image', 'echo.svg'),
            'og.default' => $this->def('Social sharing image', 'Brand', 'image', 'og-banner-light-1200x630.png'),
            'og.dark' => $this->def('Social sharing image, dark', 'Brand', 'image', 'og-banner-dark-1200x630.png', false),
        ];

        foreach (self::IMAGES as $name => $file) {
            $defs['site.image.'.$name] = $this->def('Website image: '.ucfirst($name), 'Website', 'image', $file);
        }

        $defs['site.film.home'] = $this->def('Home film (mp4)', 'Website', 'video', 'elcomware.mp4');
        $defs['site.film.home.webm'] = $this->def('Home film (webm)', 'Website', 'video', 'elcomware.webm');
        $defs['site.film.home.poster'] = $this->def('Home film poster', 'Website', 'image', 'elcomware-film.webp');

        foreach (self::DOWNLOADS as $id => $format) {
            foreach (self::LOCALES as $locale) {
                $label = ucfirst(str_replace('-', ' ', $id)).' ('.strtoupper($locale).')';
                $defs["site.download.{$id}.{$locale}"] = $this->def('Download: '.$label, 'Downloads', 'document', "{$id}-{$locale}.{$format}");
                $defs["site.download.{$id}.{$locale}.preview"] = $this->def('Download preview: '.$label, 'Downloads', 'image', "{$id}-{$locale}.jpg");
            }
        }

        return $defs;
    }

    /** True for keys that are defined or follow the open site.page.{slug}.cover pattern. */
    public function isKnown(string $key): bool
    {
        return isset($this->definitions()[$key]) || $this->isPageCover($key);
    }

    public function isPageCover(string $key): bool
    {
        return (bool) preg_match('/^site\.page\.[a-z0-9][a-z0-9-]*\.cover$/', $key);
    }

    /**
     * Slots an item of this kind may take.
     *
     * @return list<string>
     */
    public function keysFor(string $itemKind): array
    {
        $keys = [];
        foreach ($this->definitions() as $key => $def) {
            if ($def['kind'] === $itemKind) {
                $keys[] = $key;
            }
        }
        if ($itemKind === 'image') {
            $keys[] = 'site.page.{slug}.cover';
        }

        return $keys;
    }

    /** @return array{label: string, group: string, kind: string, required: bool, default: string|null}|null */
    public function find(string $key): ?array
    {
        if ($this->isPageCover($key)) {
            return $this->def('Page cover: '.explode('.', $key)[2], 'Website', 'image', null, false);
        }

        return $this->definitions()[$key] ?? null;
    }

    /** @return array{label: string, group: string, kind: string, required: bool, default: string|null} */
    private function def(string $label, string $group, string $kind, ?string $default, bool $required = true): array
    {
        return ['label' => $label, 'group' => $group, 'kind' => $kind, 'required' => $required, 'default' => $default];
    }
}
