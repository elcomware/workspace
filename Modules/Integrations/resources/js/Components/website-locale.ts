export type WebsiteLocale = {
    tag: string;
    label: string;
    href: string;
};

/** Select a server-provided public URL; prefer exact locale, then its language. */
export function websiteLocale(
    options: readonly WebsiteLocale[],
    current: string,
    selected?: string | null,
): WebsiteLocale | undefined {
    const normalize = (tag: string) => tag.toLowerCase().replaceAll('_', '-');
    const exact = normalize(current);
    const base = exact.split('-')[0];
    return (
        options.find((option) => option.tag === selected) ??
        options.find((option) => normalize(option.tag) === exact) ??
        options.find(
            (option) => normalize(option.tag).split('-')[0] === base,
        ) ??
        options[0]
    );
}

/** Keep the configured locale tag visible and accessible even for regional variants. */
export function websiteLocaleLabel(option: WebsiteLocale): string {
    return option.label.toLowerCase() === option.tag.toLowerCase()
        ? option.tag
        : option.label + ' (' + option.tag + ')';
}
