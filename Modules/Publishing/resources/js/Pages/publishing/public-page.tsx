import { Head } from '@inertiajs/react';

type PublicProps = {
    organization: { name: string; slug: string };
    site: { name: string; hostname: string; contacts: Record<string, string> };
    locale: { tag: string; direction: 'ltr' | 'rtl' };
    usedFallback: boolean;
    previewCanvas?: boolean;
    page: {
        title: string;
        description: string | null;
        revision: number;
        published_at: string | null;
        blocks: {
            id: number;
            kind: string;
            settings: Record<string, unknown>;
            body: { heading?: string; text?: string };
        }[];
    };
    menus: Record<
        string,
        { id: number; label: string; href: string; external: boolean }[]
    >;
};

export default function PublicPage({
    site,
    locale,
    usedFallback,
    previewCanvas = false,
    page,
    menus,
}: PublicProps) {
    const headerItems = menus.header ?? [];
    const footerItems = menus.footer ?? [];

    return (
        <div
            dir={locale.direction}
            lang={locale.tag}
            className="min-h-dvh bg-[var(--ew-canvas)] text-[var(--ew-ink)]"
        >
            <Head title={`${page.title} · ${site.name}`} />

            {!previewCanvas && (
                <header className="border-b border-[var(--ew-rule)] bg-[var(--ew-surface)]">
                    <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-5 py-4">
                        <strong className="text-base font-semibold tracking-tight">
                            {site.name}
                        </strong>
                        <nav className="flex flex-wrap gap-4 text-sm">
                            {headerItems.map((item) => (
                                <a
                                    key={item.id}
                                    href={item.href}
                                    className="hover:text-primary hover:underline"
                                    {...(item.external
                                        ? {
                                              target: '_blank',
                                              rel: 'noreferrer',
                                          }
                                        : {})}
                                >
                                    {item.label}
                                </a>
                            ))}
                        </nav>
                    </div>
                </header>
            )}

            <main className="mx-auto grid max-w-5xl gap-6 px-5 py-12">
                {usedFallback && (
                    <div className="rounded-md border border-[var(--ew-rule)] bg-[var(--ew-warm-tint)] px-3 py-2 text-xs">
                        Showing fallback locale ({locale.tag}).
                    </div>
                )}

                {page.blocks.map((block) => (
                    <section
                        key={block.id}
                        id={
                            typeof block.settings.anchor === 'string' &&
                            /^[a-z][a-z0-9-]*$/.test(block.settings.anchor)
                                ? block.settings.anchor
                                : undefined
                        }
                        data-spacing={
                            typeof block.settings.spacing === 'string'
                                ? block.settings.spacing
                                : 'normal'
                        }
                        className={
                            'ew-card grid gap-3 ' +
                            (block.settings.spacing === 'compact'
                                ? 'py-3 '
                                : block.settings.spacing === 'spacious'
                                  ? 'py-12 '
                                  : '') +
                            (block.settings.align === 'center'
                                ? 'text-center'
                                : '')
                        }
                    >
                        <h1 className="text-3xl font-semibold tracking-tight">
                            {block.body.heading ?? page.title}
                        </h1>
                        {block.body.text && (
                            <p className="max-w-3xl text-base leading-relaxed text-muted-foreground">
                                {block.body.text}
                            </p>
                        )}
                    </section>
                ))}
            </main>

            {!previewCanvas && (
                <footer className="border-t border-[var(--ew-rule)] bg-[var(--ew-surface)]">
                    <div className="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-4 px-5 py-6 text-xs text-muted-foreground">
                        <span>
                            {site.name} · {site.hostname}
                        </span>
                        <div className="flex flex-wrap gap-4">
                            {footerItems.map((item) => (
                                <a
                                    key={item.id}
                                    href={item.href}
                                    className="underline"
                                >
                                    {item.label}
                                </a>
                            ))}
                        </div>
                    </div>
                </footer>
            )}
        </div>
    );
}
