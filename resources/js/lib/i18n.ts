import { usePage } from '@inertiajs/react';
import { useMemo } from 'react';

export const msg = (key: string): string => key;

type Replacements = Record<string, string | number>;
type Dictionary = Record<string, string>;

export type Translate = (key: string, replacements?: Replacements) => string;

function replace(message: string, replacements: Replacements): string {
    return message.replace(
        /:([a-zA-Z_][a-zA-Z0-9_]*)/g,
        (match, token: string) => {
            const key = token.toLowerCase();
            const value = replacements[token] ?? replacements[key];
            if (value === undefined) return match;

            const text = String(value);
            if (token === token.toUpperCase()) return text.toUpperCase();
            if (token[0] === token[0].toUpperCase())
                return text.charAt(0).toUpperCase() + text.slice(1);
            return text;
        },
    );
}

export function t(
    key: string,
    replacements: Replacements = {},
    messages: Dictionary = {},
): string {
    return replace(
        Object.hasOwn(messages, key) ? messages[key] : key,
        replacements,
    );
}

const interval = /^\s*(?:\{([^}]+)\}|\[([^,]+),([^\]]+)\])\s*/;

export function tc(
    key: string,
    count: number,
    replacements: Replacements = {},
    messages: Dictionary = {},
    locale = 'en',
): string {
    const choices = (Object.hasOwn(messages, key) ? messages[key] : key)
        .split('|')
        .map((part) => part.trim());
    const fill = (message: string) =>
        replace(message, { ...replacements, count });

    for (const choice of choices) {
        const bounds = interval.exec(choice);
        if (!bounds) continue;

        const matches = bounds[1]
            ? bounds[1].split(',').some((value) => Number(value) === count)
            : (bounds[2].trim() === '*' || Number(bounds[2]) <= count) &&
              (bounds[3].trim() === '*' || count <= Number(bounds[3]));

        if (matches) return fill(choice.slice(bounds[0].length));
    }

    const index = locale === 'fr' ? Number(count > 1) : Number(count !== 1);
    return fill((choices[index] ?? choices[0]).replace(interval, ''));
}

export function useT() {
    const { locale, translations } = usePage().props;
    return useMemo(() => {
        const check = (key: string) => {
            if (import.meta.env.DEV && !Object.hasOwn(translations, key))
                console.warn('Missing translation:', locale, key);
        };

        return {
            locale,
            t: (key: string, replacements?: Replacements) => {
                check(key);
                return t(key, replacements, translations);
            },
            tc: (key: string, count: number, replacements?: Replacements) => {
                check(key);
                return tc(key, count, replacements, translations, locale);
            },
        };
    }, [locale, translations]);
}
