<?php

namespace App\Support;

/** Server-rendered discovery hints for public marketing routes, not workspace records. */
final readonly class PublicSiteSeo
{
    public const LANGUAGES = ['en', 'fr'];

    /** @param array<string, string> $alternates */
    public function __construct(
        public string $language,
        public ?string $canonical = null,
        public array $alternates = [],
        public bool $noIndex = true,
    ) {}

    public static function origin(): ?string
    {
        $url = config('app.url');
        if (! is_string($url) || preg_match('~\Ahttps?://(?:[a-z0-9.-]+|\[[0-9a-f:]+\])(?::[0-9]{1,5})?/?\z~iD', $url) !== 1) {
            return null;
        }
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'])) {
            return null;
        }

        $host = $parts['host'];
        $validHost = str_starts_with($host, '[')
            ? filter_var(trim($host, '[]'), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            : filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;

        return $validHost ? rtrim($url, '/') : null;
    }

    public static function path(string $language, string $path): string
    {
        return '/'.$language.'/'.($path === '' ? '' : $path.'/');
    }

    /** @param array<string,string> $paths */
    public static function editorial(string $language, array $paths, bool $preview): self
    {
        $origin = self::origin();
        if ($preview || $origin === null || ! isset($paths[$language])) {
            return new self($language);
        }

        $alternates = [];
        if (isset($paths['en'], $paths['fr'])) {
            foreach (self::LANGUAGES as $alternate) {
                $alternates[$alternate] = $origin.self::path($alternate, $paths[$alternate]);
            }
            $alternates['x-default'] = $alternates['en'];
        }

        return new self($language, $origin.self::path($language, $paths[$language]), $alternates, false);
    }

    /** @param list<string> $publishedLanguages */
    public static function page(string $language, string $path, bool $preview, array $publishedLanguages = self::LANGUAGES, ?string $slug = null): self
    {
        $origin = self::origin();
        if ($preview || $origin === null || ! in_array($language, $publishedLanguages, true)) {
            return new self($language);
        }

        $suffix = $slug === null ? '' : '?slug='.rawurlencode($slug);
        $canonical = $origin.self::path($language, $path).$suffix;
        $alternates = [];
        if (count(array_intersect(self::LANGUAGES, $publishedLanguages)) === count(self::LANGUAGES)) {
            foreach (self::LANGUAGES as $alternate) {
                $alternates[$alternate] = $origin.self::path($alternate, $path).$suffix;
            }
            $alternates['x-default'] = $alternates['en'];
        }

        return new self($language, $canonical, $alternates, false);
    }
}
