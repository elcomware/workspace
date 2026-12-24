<?php

namespace App\Support;

use RuntimeException;

/** Build-time only: combine canonical locale fragments into Laravel's native JSON dictionary. */
final class TranslationCatalogueSource
{
    /** @return array<string, array<string, string>> */
    public function compile(string $root): array
    {
        $catalogues = [];
        $byLocale = [];
        foreach (glob(rtrim($root, '/').'/*', GLOB_ONLYDIR) ?: [] as $directory) {
            $locale = basename($directory);
            if (! preg_match('/^[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*$/D', $locale)) {
                throw new RuntimeException('Invalid catalogue locale: '.$locale);
            }

            $groups = [];
            $combined = [];
            foreach (glob($directory.'/*.json') ?: [] as $path) {
                $domain = basename($path, '.json');
                if (! preg_match('/^[a-z][a-z0-9-]*$/D', $domain)) {
                    throw new RuntimeException('Invalid catalogue domain: '.$domain);
                }
                $messages = $this->read($path);
                foreach ($messages as $key => $value) {
                    if (array_key_exists($key, $combined)) {
                        throw new RuntimeException("Duplicate translation key in {$locale}/{$domain}: {$key}");
                    }
                    $combined[$key] = $value;
                }
                $groups[$domain] = $messages;
            }
            if ($groups === []) {
                throw new RuntimeException('Empty catalogue locale: '.$locale);
            }
            ksort($groups, SORT_STRING);
            ksort($combined, SORT_STRING);
            $byLocale[$locale] = $groups;
            $catalogues[$locale] = $combined;
        }

        if (! isset($byLocale['en'], $byLocale['fr'])) {
            throw new RuntimeException('English and French catalogues are required.');
        }

        foreach ($byLocale as $locale => $groups) {
            if (array_keys($groups) !== array_keys($byLocale['en'])) {
                throw new RuntimeException('Catalogue domains differ from English: '.$locale);
            }
            foreach ($groups as $domain => $messages) {
                $reference = $byLocale['en'][$domain];
                $keys = array_keys($messages);
                $expected = array_keys($reference);
                sort($keys, SORT_STRING);
                sort($expected, SORT_STRING);
                if ($keys !== $expected) {
                    throw new RuntimeException("Translation keys differ from English: {$locale}/{$domain}");
                }
                foreach ($messages as $key => $value) {
                    if ($this->placeholders($value) !== $this->placeholders($reference[$key])) {
                        throw new RuntimeException("Translation placeholders differ: {$locale}/{$domain}: {$key}");
                    }
                }
            }
        }

        ksort($catalogues, SORT_STRING);

        return $catalogues;
    }

    /** @param array<string, string> $messages */
    public static function json(array $messages): string
    {
        ksort($messages, SORT_STRING);

        return self::encode($messages);
    }

    /** @return array<string, string> */
    private function read(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException('Cannot read catalogue: '.$path);
        }
        $decoded = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || $decoded === [] || array_is_list($decoded)) {
            throw new RuntimeException('Expected a nonempty translation object: '.$path);
        }
        $messages = [];
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || trim($key) === '' || ! is_string($value) || trim($value) === '') {
                throw new RuntimeException('Expected nonempty translation strings: '.$path);
            }
            $messages[$key] = $value;
        }

        // JSON decoding would otherwise quietly discard duplicate keys in a single file.
        // A canonical re-encoding with the same insertion order also rejects that case.
        if (self::encode($messages) !== $raw) {
            throw new RuntimeException('Catalogue must be formatted JSON without duplicate keys: '.$path);
        }

        return $messages;
    }

    /** @param array<string, string> $messages */
    private static function encode(array $messages): string
    {
        return json_encode($messages, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /** @return list<string> */
    private function placeholders(string $message): array
    {
        preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $message, $matches);
        // Locales can have a different number of plural variants, but may not lose
        // or introduce placeholder names.
        $names = array_values(array_unique($matches[0]));
        sort($names, SORT_STRING);

        return $names;
    }
}
