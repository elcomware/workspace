import type {
    Layout,
    PageBlock,
    PageCopy,
    Translation,
} from '@/pages/site/lib/page-blocks';
export * from '@/pages/site/lib/page-blocks';

// Port of the prototype's site/pages.ts: block types, the built-in page templates
// (their stable section ids), images and link checks. pageURL/layouts are
// replaced by server data (PageBuilderScreenData).

export const uid = () =>
    crypto.randomUUID?.() ??
    Date.now().toString(36) + Math.random().toString(36).slice(2);
export type PageConfig = { items: Layout[] };
export type TemplateSection = {
    id: string;
    name: string;
    selector: string;
    title?: string;
    text?: string;
    marker?: string;
    edit?: string;
};
export type Template = Translation & {
    id: string;
    path: string;
    container: string;
    parts: TemplateSection[];
};

const intro: TemplateSection = {
    id: 'intro',
    name: 'Introduction',
    selector: '.overview',
    title: 'h1',
    marker: '.eyebrow',
    text: '.summary',
};
const stage = (id: string, name: string, index: number): TemplateSection => ({
    id,
    name,
    selector: '.stage:nth-child(' + (index + 4) + ')',
    title: 'h2',
    text: 'div:last-child > p',
});
const row = (id: string, name: string, index: number): TemplateSection => ({
    id,
    name,
    selector: '.row:nth-child(' + (index + 2) + ')',
    title: 'h2',
    text: 'p',
});
const homeSection = (
    id: string,
    name: string,
    edit?: string,
): TemplateSection => ({
    id,
    name,
    selector: '#' + id,
    title: 'h2',
    marker: '.eyebrow',
    edit,
});
const detail = (
    group: 'work' | 'services' | 'insights',
    id: string,
    en: string,
    fr: string,
): Template => {
    const service = group === 'services';
    const work = group === 'work';
    const parts: TemplateSection[] = [
        {
            id: 'intro',
            name: 'Introduction',
            selector: 'header.paired',
            edit: id,
        },
    ];
    if (service)
        parts.push({
            id: 'offers',
            name: 'Packages and prices',
            selector: '#package',
            edit: 'offers',
        });
    if (work)
        parts.push({
            id: 'notice',
            name: 'Example project notice',
            selector: 'p.notice',
        });
    if (group === 'insights')
        parts.push({
            id: 'article',
            name: 'Article',
            selector: '.story',
            edit: id,
        });
    else {
        parts.push({
            id: 'context',
            name: service ? 'Where we start' : 'The challenge',
            selector: '[data-block="context"]',
            title: 'h2',
            edit: id,
        });
        if (work)
            parts.push({
                id: 'approach',
                name: 'Our approach',
                selector: '[data-block="approach"]',
                title: 'h2',
                edit: id,
            });
        parts.push({
            id: 'scope',
            name: service ? 'Deliverables' : 'The proposal',
            selector: '[data-block="scope"]',
            title: 'h2',
            edit: id,
        });
        parts.push({
            id: 'hand-off',
            name: service ? 'Handover' : 'Testing',
            selector: '[data-block="hand-off"]',
            title: 'h2',
            edit: id,
        });
    }
    if (group === 'insights')
        parts.push({
            id: 'resources',
            name: 'Related resources',
            selector: '.related-resources',
            title: 'h2',
            text: '.description',
        });
    parts.push({ id: 'related', name: 'Related pages', selector: '.related' });
    return {
        id: group + '-' + id,
        path: group + '/' + id,
        en,
        fr,
        container: '[data-detail]',
        parts,
    };
};
const template = (
    path: string,
    en: string,
    fr: string,
    parts: TemplateSection[],
    container = '.inside',
): Template => ({ id: path || 'home', path, en, fr, container, parts });

export const templates: Template[] = [
    template(
        '',
        'Homepage',
        'Accueil',
        [
            {
                id: 'hero',
                name: 'Opening carousel',
                selector: '.fr-cover',
                edit: 'home',
            },
            {
                id: 'band',
                name: 'Service shortcuts',
                selector: '.fr-band',
                edit: 'cms',
            },
            {
                id: 'story',
                name: 'Our story',
                selector: '#story',
                edit: 'story',
            },
            homeSection('services', 'Our services', 'cms'),
            homeSection('tools', 'Free tools'),
            homeSection('journal', 'Latest articles', 'cms'),
        ],
        '#front .front',
    ),
    template(
        'pricing',
        'Service planner',
        'Sélection de services',
        [
            intro,
            {
                id: 'pricing',
                name: 'Offer planner',
                selector: '#front',
                edit: 'offers',
            },
        ],
        '.fr-planner',
    ),
    template(
        'resources',
        'Resource library',
        'Bibliothèque de ressources',
        [
            intro,
            {
                id: 'tools',
                name: 'Interactive tools',
                selector: '#tools',
                title: 'h2',
                marker: '.eyebrow',
                text: '.stage-summary',
            },
            {
                id: 'publication',
                name: 'Publication',
                selector: '#publications',
                marker: '.eyebrow',
                title: 'h2',
                text: '.description',
            },
            {
                id: 'letterhead',
                name: 'Letterhead',
                selector: '#letterhead',
                title: 'h2',
                text: '.description',
            },
            {
                id: 'profile',
                name: 'Identity profile',
                selector: '#identity-profile',
                title: 'h2',
                text: '.description',
            },
            {
                id: 'workflow',
                name: 'Workflow map',
                selector: '#workflow-plan',
                title: 'h2',
                text: '.description',
            },
            {
                id: 'launch',
                name: 'Launch checklist',
                selector: '#launch-check',
                title: 'h2',
                text: '.description',
            },
            {
                id: 'journal',
                name: 'Journal link',
                selector: '.library-journal',
                title: 'h2',
                text: '.description',
            },
        ],
        '.resource-library',
    ),
    template(
        'discover',
        'Identity discovery',
        'Diagnostic d’identité',
        [
            {
                ...intro,
                id: 'wizard',
                name: 'Identity questionnaire',
                selector: '.discovery',
                title: '#discover-title',
            },
        ],
        '#main',
    ),
    ...[
        ['develop', 'Workflow planner', 'Planificateur de processus'],
        ['deploy', 'Launch readiness check', 'Vérification avant lancement'],
    ].map(([path, en, fr]) =>
        template(
            path,
            en,
            fr,
            [
                intro,
                {
                    id: 'tool',
                    name: 'Interactive planner',
                    selector: '.st-workspace',
                    title: '.st-title',
                    text: '.st-instructions',
                },
            ],
            '.stage-tool',
        ),
    ),
    template(
        'letterhead',
        'Letterhead designer',
        'Créateur de papier à en-tête',
        [
            intro,
            {
                id: 'editor',
                name: 'Designer',
                selector: '.lh-editor',
                title: 'h2',
            },
            {
                id: 'next',
                name: 'Next steps',
                selector: '.lh-next',
                title: 'h2',
                text: 'p',
            },
        ],
        '.letterhead',
    ),
    template('services', 'Services', 'Services', [
        intro,
        {
            id: 'services',
            name: 'Service catalogue',
            selector: '[data-list="service"]',
            edit: 'cms',
        },
        { id: 'next', name: 'Next steps', selector: '.service-index-next' },
    ]),
    detail(
        'services',
        'identity',
        'Identity and media',
        'Identité et communication',
    ),
    detail(
        'services',
        'technology',
        'Digital workflows',
        'Outils et processus numériques',
    ),
    detail(
        'services',
        'environment',
        'Workspaces and labs',
        'Espaces de travail et laboratoires',
    ),
    template('work', 'Our work', 'Nos projets', [
        intro,
        {
            id: 'gallery',
            name: 'Project gallery',
            selector: '[data-work-index]',
            edit: 'cms',
        },
    ]),
    detail('work', 'school', 'Visual identity', 'Identité visuelle'),
    detail('work', 'library', 'Website', 'Site internet'),
    detail('work', 'ngo', 'Software', 'Logiciel'),
    detail('work', 'reception', 'Workspace', 'Espace de travail'),
    template('products', 'Products', 'Produits', [
        intro,
        {
            id: 'studiora',
            name: 'Studiora',
            selector: '#studiora',
            marker: '.eyebrow',
            title: 'h2',
            text: 'div:last-child > p',
        },
        {
            id: 'booksmith',
            name: 'BookSmith',
            selector: '#booksmith',
            marker: '.eyebrow',
            title: 'h2',
            text: 'div:last-child > p',
        },
    ]),
    template('about', 'About us', 'À propos', [
        intro,
        {
            id: 'story',
            name: 'Our story',
            selector: '[data-story]',
            edit: 'story',
        },
        {
            id: 'method',
            name: 'Our method',
            selector: '.method',
            title: 'h2',
            marker: '.eyebrow',
        },
        stage('discover', 'Discover', 0),
        stage('develop', 'Develop', 1),
        stage('deploy', 'Deploy', 2),
    ]),
    template(
        'careers',
        'Careers',
        'Carrières',
        [
            intro,
            {
                id: 'roles',
                name: 'Open positions and applications',
                selector: '#open-positions',
            },
            {
                id: 'joining',
                name: 'Joining the team',
                selector: '.career-welcome',
                title: 'h2',
                text: 'p',
            },
        ],
        '.career-page',
    ),
    template('insights', 'Journal', 'Journal', [
        intro,
        {
            id: 'articles',
            name: 'Article list',
            selector: '[data-insights]',
            edit: 'cms',
        },
    ]),
    detail('insights', 'brand-guide', 'Brand guide', 'Charte graphique'),
    detail('insights', 'handoffs', 'Handoffs', 'Transmissions'),
    detail('insights', 'shared-desk', 'Shared desk', 'Bureau partagé'),
    template(
        'contact',
        'Project brief',
        'Cahier des charges',
        [
            {
                id: 'form',
                name: 'Project form',
                selector: '.enquiry',
                title: '#brief-title',
                marker: '.short-hero .eyebrow',
                text: '.short-hero .summary',
            },
        ],
        '#main',
    ),
    template('privacy', 'Privacy', 'Confidentialité', [
        intro,
        row('submission', 'Test briefs', 0),
        row('access', 'Access', 1),
        row('download', 'Downloads', 2),
        row('settings', 'Browser settings', 3),
        { id: 'back', name: 'Return to the form', selector: '.btn' },
    ]),
];
export const emptyCopy = (): PageCopy => ({
    marker: '',
    title: '',
    text: '',
    action: '',
    alt: '',
});
/** Section settings the builder adds to a block (stored in the block's settings). */
export type SectionSettings = {
    /** Vertical padding of the section on the website. */
    spacing: 'compact' | 'normal' | 'spacious';
    align: 'start' | 'center';
    /** Lower-case slug used as the section's id for in-page links. */
    anchor: string;
};
export function block(
    kind: PageBlock['kind'],
    id = uid(),
): PageBlock & SectionSettings {
    return {
        id,
        kind,
        visible: true,
        en: emptyCopy(),
        fr: emptyCopy(),
        icon: kind === 'callout' ? 'messages' : '',
        image: kind === 'feature' ? 'atelier' : '',
        href: '',
        pattern: kind === 'callout' ? 'lines' : 'none',
        tone:
            kind === 'feature' ? 'soft' : kind === 'callout' ? 'ink' : 'paper',
        flipped: false,
        spacing: 'normal',
        align: 'start',
        anchor: '',
    };
}
