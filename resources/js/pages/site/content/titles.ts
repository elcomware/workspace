// Public marketing titles and descriptions for canonical routes.
import { editorial } from '../lib/editorial';
import type { Lang } from '../lib/model';
import { useT, type Translate } from '@/lib/i18n';
import { useEntries } from '../lib/content';
import { usePage } from '@inertiajs/react';
import type { PublicEntry } from '../lib/model';

export function pageMeta(lang: Lang, path: string, t: Translate) {
    const names: Record<string, string> = {
        '': t('Build for how you work'),
        page: t('Studio page'),
        concepts: t('Website design concepts'),
        'concepts/studio': t('Studio website concept'),
        'concepts/work': t('Portfolio website concept'),
        'concepts/institution': t('Institution website concept'),
        pricing: t('Service planner'),
        resources: t('Resource library'),
        develop: t('Workflow planner'),
        deploy: t('Launch readiness check'),
        discover: t('Identity discovery'),
        letterhead: t('Letterhead designer'),
        cv: t('CV designer'),
        careers: t('Careers'),
        contact: t('Project request'),
        privacy: t('Privacy'),
        services: t('Services'),
        work: t('Our work and concepts'),
        insights: t('Studio journal'),
        about: t('About'),
        products: t('Products'),
        sectors: t('Sectors'),
        '404': t('Page not found'),
    };
    const descriptions: Record<string, string> = {
        '': t(
            'Elcomware designs digital workflows, workspaces and labs, and identity and media for institutions and their teams.',
        ),
        page: t('Explore a published page from the Elcomware studio.'),
        concepts: t(
            'Explore different website design approaches, from a studio introduction to a project-led portfolio or institutional experience.',
        ),
        'concepts/studio': t(
            'A people-first website concept highlighting brand identity, digital tools and working environments.',
        ),
        'concepts/work': t(
            'A portfolio-led website concept showing design approaches through illustrative examples.',
        ),
        'concepts/institution': t(
            'A website concept for institutions planning a launch or improving the way their teams work.',
        ),
        pricing: t(
            'Explore service offers and assemble a project brief based on the published catalogue.',
        ),
        resources: t(
            'Find practical resources and tools for clarifying needs, planning workflows and preparing a launch.',
        ),
        discover: t(
            'Clarify your identity, audience and communication needs before commissioning design work.',
        ),
        develop: t(
            'Map a working process, identify its handoffs and plan the tools your team needs.',
        ),
        deploy: t(
            'Check what your team needs to prepare, test and hand over a new solution before launch.',
        ),
        letterhead: t(
            'Prepare a sample letterhead layout around your organisation’s visual identity.',
        ),
        cv: t(
            'Create an editable CV with a local live preview, layouts and PDF printing.',
        ),
        careers: t(
            'Browse open positions at Elcomware and discover our recruitment process.',
        ),
        contact: t(
            'Tell Elcomware about your organisation, your goals and the project you would like to explore.',
        ),
        privacy: t(
            'Understand how project enquiries and downloaded copies are handled on the Elcomware website.',
        ),
        services: t(
            'Explore Elcomware’s services: digital workflows, workspaces and labs, and identity and media.',
        ),
        work: t(
            'Explore illustrative design studies for a school, library, grants team and reception environment.',
        ),
        insights: t(
            'Read practical studio articles about brand consistency, digital handoffs and shared working spaces.',
        ),
        about: t(
            'Learn how the Elcomware studio in Lomé brings design, software engineering and ergonomics together.',
        ),
        products: t(
            'Browse published Elcomware products, service offers and development concepts.',
        ),
        sectors: t(
            'See how working environments, institutional needs and daily processes shape our design approach.',
        ),
        '404': t(
            'This page could not be found. Return to the Elcomware website.',
        ),
    };
    const [section, slug] = path.split('/');
    const detail = ['work', 'services', 'insights'].includes(section)
        ? editorial[lang][section as 'work' | 'services' | 'insights'].find(
              (item) => item.id === slug,
          )
        : undefined;
    const title = detail?.title ?? names[path] ?? names['404'];
    const description =
        detail?.intro ?? descriptions[path] ?? descriptions['404'];

    return { title, description };
}

export function usePageMeta(lang: Lang, path: string) {
    const { t } = useT();
    const entries = useEntries();
    const { editorialDetail, editorialState } = usePage<{
        editorialDetail?: PublicEntry;
        editorialState?: { story: string };
    }>().props;
    if (path === 'about') {
        if (editorialState?.story === 'unavailable')
            return {
                title: t('This page is no longer available.'),
                description: '',
            };
        const story = entries.find((entry) => entry.kind === 'story')
            ?.published?.[lang];
        if (story?.title.trim())
            return { title: story.title, description: story.summary };
    }
    const authored = editorialDetail?.published?.[lang];
    if (authored?.title.trim())
        return { title: authored.title, description: authored.summary };
    const [section, slug] = path.split('/');
    const kind =
        section === 'services'
            ? 'service'
            : section === 'work'
              ? 'work'
              : section === 'insights'
                ? 'article'
                : null;
    if (
        kind &&
        slug &&
        editorial[lang][section as 'services' | 'work' | 'insights'].some(
            (item) => item.id === slug,
        )
    ) {
        const copy = entries.find(
            (entry) => entry.kind === kind && entry.id === slug,
        )?.published?.[lang];
        return copy?.title.trim()
            ? { title: copy.title, description: copy.summary }
            : {
                  title: t('This page is no longer available.'),
                  description: '',
              };
    }
    return pageMeta(lang, path, t);
}
