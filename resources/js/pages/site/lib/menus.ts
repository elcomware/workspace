import type { Lang } from './model';

type Translation = Record<Lang, string>;
export type MenuLink = Translation & {
    id: string;
    href: string;
    icon: string;
    hidden: boolean;
    desc?: Translation;
    iconMedia?: string | null;
    resolved?: boolean;
};
export type MenuColumn = Translation & {
    id: string;
    href: string;
    icon: string;
    hidden?: boolean;
    links: MenuLink[];
    iconMedia?: string | null;
    resolved?: boolean;
};
export type MenuGroup = Omit<MenuLink, 'desc'> & { columns: MenuColumn[] };
export const publicContact = {
    organisation: 'Elcomware',
    address: '',
    phone: '',
    email: '',
    linkedin: '',
    github: '',
    whatsapp: '',
    facebook: '',
    instagram: '',
    youtube: '',
    x: '',
};
export type PublicContact = typeof publicContact & {
    socials?: { label: string; url: string }[];
};
export type MenuConfig = {
    careersAdded?: boolean;
    authoritative?: boolean;
    contact?: PublicContact;
    header: MenuGroup[];
    footer: MenuGroup[];
    utility?: MenuLink[];
    rail?: MenuLink[];
    tagline: Translation;
    cta: MenuLink;
};

function careersLink(zone: 'header' | 'footer'): MenuLink {
    return {
        id: zone === 'header' ? 'careers' : 'foot-careers',
        en: 'Careers',
        fr: 'Carrières',
        href: '/en/careers/',
        icon: 'briefcase',
        hidden: false,
        ...(zone === 'header'
            ? {
                  desc: {
                      en: 'Find an open role and see how we hire.',
                      fr: 'Découvrez nos offres et les étapes du recrutement.',
                  },
              }
            : {}),
    };
}

// Keep local links in one language-independent tree. Never emit untrusted URL schemes.
export function menuHref(href: string, lang: Lang): string {
    if (typeof href !== 'string' || /[\s\\\p{Cc}]/u.test(href)) return '#';
    try {
        if (/^https:\/\//i.test(href)) {
            const url = new URL(href);
            return url.protocol === 'https:' && !url.username && !url.password
                ? url.href
                : '#';
        }
        if (!/^\/(en|fr|office)\//.test(href)) return '#';
        const path = new URL(href, 'https://elcomware.invalid').pathname;
        if (
            !path.startsWith(href.slice(0, href.indexOf('/', 1) + 1)) ||
            path !== href.split(/[?#]/)[0]
        )
            return '#';
        // Enter through Fortify. Signed-in staff are redirected to the dashboard.
        if (href.startsWith('/office/#portal')) return '/portal';
        if (href.startsWith('/office/')) return '/login';
        const route = href.replace(/^\/(en|fr)\//, '/' + lang + '/');
        return route.replace(
            /^(\/(?:en|fr)\/)#(work|pricing|process)$/,
            (_, base, key) =>
                base + (key === 'process' ? 'about/#method' : key + '/'),
        );
    } catch {
        return '#';
    }
}

/** Resolved public CMS links have already been checked against site and publication. */
export function menuItemHref(
    item: { href: string; resolved?: boolean },
    lang: Lang,
): string {
    if (!item.resolved) return menuHref(item.href, lang);
    const href = item.href;
    if (typeof href !== 'string' || /[\s\\\p{Cc}]/u.test(href)) return '#';
    if (/^https:\/\//i.test(href)) return menuHref(href, lang);
    if (!href.startsWith('/') || href.startsWith('//')) return '#';
    try {
        const url = new URL(href, 'https://elcomware.invalid');
        if (
            url.origin !== 'https://elcomware.invalid' ||
            url.pathname !== href.split(/[?#]/)[0] ||
            !/^\/[a-zA-Z0-9/_-]*$/.test(url.pathname)
        )
            return '#';
        return href;
    } catch {
        return '#';
    }
}

/** Utility/rail shortcuts derive from the published tree, never resurrect hidden items. */
export function publishedShortcuts(
    config: MenuConfig,
    lang: Lang,
    destinations: readonly string[],
): MenuLink[] {
    const flattened: MenuLink[] = [];
    for (const group of [...config.header, ...config.footer]) {
        if (group.hidden) continue;
        flattened.push(group);
        for (const column of group.columns) {
            if (column.hidden) continue;
            flattened.push({ ...column, hidden: false });
            for (const item of column.links)
                if (!item.hidden) flattened.push(item);
        }
    }
    const used = new Set<string>();
    return flattened.filter((item) => {
        const href = menuItemHref(item, lang);
        if (!href.startsWith('/' + lang + '/')) return false;
        const path = href
            .slice(lang.length + 2)
            .split(/[?#]/)[0]
            .replace(/\/$/, '');
        if (!destinations.includes(path) || used.has(path)) return false;
        used.add(path);
        return true;
    });
}

function link(
    id: string,
    en: string,
    fr: string,
    icon: string,
    href: string,
    description?: string,
    french?: string,
): MenuLink {
    return {
        id,
        en,
        fr,
        icon,
        href,
        hidden: false,
        ...(description ? { desc: { en: description, fr: french ?? '' } } : {}),
    };
}
function column(
    id: string,
    en: string,
    fr: string,
    icon: string,
    href: string,
    links: MenuLink[],
): MenuColumn {
    return { id, en, fr, icon, href, links };
}
function group(
    id: string,
    en: string,
    fr: string,
    icon: string,
    href: string,
    columns: MenuColumn[] = [],
): MenuGroup {
    return { id, en, fr, icon, href, hidden: false, columns };
}
const discover = '/en/services/identity/';
const develop = '/en/services/technology/';
const deploy = '/en/services/environment/';
const services = group(
    'services',
    'Our services',
    'Nos services',
    'layers',
    '/en/services/',
    [
        column(
            'discover',
            'Identity and media',
            'Identité et communication',
            'compass',
            discover,
            [
                link(
                    'purpose',
                    'Purpose & positioning',
                    'Mission et positionnement',
                    'target',
                    discover + '#offer-purpose',
                    'Who you serve and why your work matters.',
                    'Vos publics et votre raison d’être.',
                ),
                link(
                    'voice',
                    'Naming & messaging',
                    'Nom et messages',
                    'messages',
                    discover + '#offer-voice',
                    'A name, a voice and the words to tell your story.',
                    'Un nom, un ton et les mots pour raconter votre histoire.',
                ),
                link(
                    'identity',
                    'Visual identity',
                    'Identité visuelle',
                    'palette',
                    discover + '#offer-identity',
                    'Logo, colours, type and brand guidelines.',
                    'Logo, couleurs, typographie et charte graphique.',
                ),
            ],
        ),
        column(
            'develop',
            'Digital workflows',
            'Outils et processus numériques',
            'layers',
            develop,
            [
                link(
                    'websites',
                    'Websites',
                    'Sites web',
                    'monitor',
                    develop + '#offer-technology',
                    'A site your team can update.',
                    'Un site facile à mettre à jour.',
                ),
                link(
                    'software',
                    'Software & workflows',
                    'Logiciels et processus',
                    'code',
                    develop + '#offer-software',
                    'Bring tasks, records and approvals together.',
                    'Reliez tâches, dossiers et validations.',
                ),
                link(
                    'launch',
                    'Launch & migration',
                    'Mise en ligne et migration',
                    'cloud',
                    deploy + '#offer-launch',
                    'Test a migration and plan the switch.',
                    'Testez la migration et planifiez la bascule.',
                ),
            ],
        ),
        column(
            'deploy',
            'Workspaces and labs',
            'Espaces de travail et laboratoires',
            'rocket',
            deploy,
            [
                link(
                    'spaces',
                    'Ergonomic spaces',
                    'Espaces ergonomiques',
                    'armchair',
                    develop + '#offer-spaces',
                    'A measured layout and equipment list.',
                    'Un plan coté et une liste d’équipements.',
                ),
                link(
                    'installation',
                    'Installation & fit-out',
                    'Installation et aménagement',
                    'wrench',
                    deploy + '#offer-environment',
                    'Set up each workstation, from desk to device.',
                    'Installez chaque poste, du bureau à l’écran.',
                ),
                link(
                    'training',
                    'Training & support',
                    'Formation et assistance',
                    'graduation',
                    deploy + '#offer-training',
                    'Training and support agreed for your project.',
                    'Une formation et un accompagnement convenus pour votre projet.',
                ),
            ],
        ),
        column(
            'products',
            'Our products',
            'Nos produits',
            'grid',
            '/en/products/',
            [
                link(
                    'studiora',
                    'Studiora',
                    'Studiora',
                    'panels',
                    '/en/products/#studiora',
                    'Visual site builder in development.',
                    'Éditeur visuel de sites en développement.',
                ),
                link(
                    'booksmith',
                    'BookSmith',
                    'BookSmith',
                    'book',
                    '/en/products/#booksmith',
                    'Book publishing tool in development.',
                    'Outil d’édition de livres en développement.',
                ),
            ],
        ),
    ],
);
const work = group(
    'work',
    'Explore our work',
    'Nos projets',
    'folder',
    '/en/work/',
    [
        column(
            'brand-work',
            'Brand identity',
            'Identité visuelle',
            'palette',
            '/en/work/school/',
            [
                link(
                    'school',
                    'School admissions kit',
                    'Dossier d’admission',
                    'file',
                    '/en/work/school/',
                    'One identity across letters, forms and signage.',
                    'Une identité pour les courriers, formulaires et panneaux.',
                ),
            ],
        ),
        column(
            'web-work',
            'Websites',
            'Sites web',
            'monitor',
            '/en/work/library/',
            [
                link(
                    'library',
                    'Library website',
                    'Site de bibliothèque',
                    'book',
                    '/en/work/library/',
                    'Help readers find the information they need.',
                    'Aider les lecteurs à trouver les informations utiles.',
                ),
            ],
        ),
        column(
            'software-work',
            'Software',
            'Logiciels',
            'code',
            '/en/work/ngo/',
            [
                link(
                    'ngo',
                    'Grant review workflow',
                    'Suivi des subventions',
                    'layers',
                    '/en/work/ngo/',
                    'Follow an application from receipt to decision.',
                    'Suivre une demande du dépôt à la décision.',
                ),
            ],
        ),
        column(
            'space-work',
            'Workspaces',
            'Espaces de travail',
            'armchair',
            '/en/work/reception/',
            [
                link(
                    'reception',
                    'Reception redesign',
                    'Réaménagement de l’accueil',
                    'building',
                    '/en/work/reception/',
                    'A shared desk that works across shifts.',
                    'Un comptoir adapté à plusieurs équipes.',
                ),
            ],
        ),
    ],
);
const about = group('about', 'About us', 'À propos', 'people', '/en/about/', [
    column('studio', 'Elcomware', 'Elcomware', 'building', '/en/about/', [
        link(
            'story',
            'Our story',
            'Notre histoire',
            'book',
            '/en/about/',
            'Why we design around the people doing the work.',
            'Pourquoi nous partons du travail réel de chacun.',
        ),
        link(
            'process',
            'How we work',
            'Notre méthode',
            'compass',
            '/en/about/#method',
            'Start with the work you need today.',
            'Partir de vos besoins actuels.',
        ),
    ]),
    column(
        'contact',
        'Work with us',
        'Travailler ensemble',
        'briefcase',
        '/en/contact/',
        [
            careersLink('header'),
            link(
                'brief',
                'Start a project',
                'Parlons de votre projet',
                'pen',
                '/en/contact/',
                'Tell us about your team and its priorities.',
                'Présentez-nous votre équipe et ses priorités.',
            ),
            link(
                'client',
                'Client portal',
                'Portail client',
                'shield',
                '/office/#portal',
                'Review progress, files and support requests.',
                'Suivre vos projets, fichiers et demandes d’aide.',
            ),
        ],
    ),
]);
const journal = group(
    'journal',
    'Resources',
    'Ressources',
    'book',
    '/en/resources/',
    [
        column(
            'reading',
            'Studio journal',
            'Journal du studio',
            'pen',
            '/en/insights/',
            [
                link(
                    'posts',
                    'All articles',
                    'Tous les articles',
                    'booklet',
                    '/en/insights/',
                    'Advice on identity, software and spaces.',
                    'Des conseils en identité, logiciels et espaces.',
                ),
                link(
                    'guides',
                    'Publications',
                    'Publications',
                    'book',
                    '/en/resources/#publications',
                    'Download our practical guides.',
                    'Téléchargez nos guides pratiques.',
                ),
            ],
        ),
        column(
            'files',
            'Free templates',
            'Modèles gratuits',
            'folder',
            '/en/resources/#templates',
            [
                link(
                    'map',
                    'Workflow map',
                    'Cartographie des processus',
                    'layers',
                    '/en/resources/#workflow-plan',
                ),
                link(
                    'checks',
                    'Launch checklist',
                    'Liste de contrôle du lancement',
                    'rocket',
                    '/en/resources/#launch-check',
                ),
                link(
                    'paper',
                    'Letterhead',
                    'Papier à en-tête',
                    'file',
                    '/en/resources/#letterhead',
                ),
                link(
                    'profile',
                    'Identity profile',
                    'Profil de marque',
                    'plans',
                    '/en/resources/#identity-profile',
                ),
            ],
        ),
        column(
            'guided',
            'Free tools',
            'Outils gratuits',
            'tool',
            '/en/resources/#tools',
            [
                link(
                    'identity-check',
                    'Identity discovery',
                    'Diagnostic d’identité',
                    'compass',
                    '/en/discover/',
                    'Get an initial proposal for your organisation.',
                    'Obtenez une première proposition adaptée.',
                ),
                link(
                    'workflow',
                    'Workflow planner',
                    'Planificateur de processus',
                    'layers',
                    '/en/develop/',
                    'Map a task and spot delays.',
                    'Repérez les étapes qui ralentissent le travail.',
                ),
                link(
                    'launch-tool',
                    'Launch readiness check',
                    'Vérification avant lancement',
                    'rocket',
                    '/en/deploy/',
                    'Check what still needs attention.',
                    'Vérifiez les préparatifs en cours.',
                ),
                link(
                    'designer',
                    'Letterhead designer',
                    'Créateur de papier à en-tête',
                    'palette',
                    '/en/letterhead/',
                    'Create and print a letterhead.',
                    'Créez et imprimez votre papier à en-tête.',
                ),
            ],
        ),
    ],
);
const planner = link(
    'estimate',
    'Offers & pricing',
    'Offres et tarifs',
    'plans',
    '/en/pricing/',
);
services.columns[3].links.push(planner);
const workspace = group(
    'workspace',
    'Workspace',
    'Espaces',
    'grid',
    '/office/',
    [
        column('access', 'Access', 'Accès', 'grid', '/office/', [
            link(
                'portal',
                'Client portal',
                'Portail client',
                'shield',
                '/office/#portal',
                'Projects, reviews and support',
                'Projets, validations et assistance',
            ),
            link(
                'team',
                'Team workspace',
                'Espace équipe',
                'people',
                '/office/',
                'Dashboard and operations',
                'Tableau de bord et activités',
            ),
        ]),
    ],
);
function directory(
    id: string,
    en: string,
    fr: string,
    icon: string,
    href: string,
    links: MenuLink[],
) {
    return group(id, en, fr, icon, href, [
        column(id + '-links', en, fr, icon, href, links),
    ]);
}
export const defaultMenus: MenuConfig = {
    careersAdded: true,
    contact: publicContact,
    header: [about, services, work, journal, workspace],
    footer: [
        directory(
            'foot-services',
            'Services',
            'Services',
            'layers',
            '/en/services/',
            [
                link(
                    'foot-discover',
                    'Identity and media',
                    'Identité et communication',
                    'compass',
                    discover,
                ),
                link(
                    'foot-develop',
                    'Digital workflows',
                    'Outils et processus numériques',
                    'layers',
                    develop,
                ),
                link(
                    'foot-deploy',
                    'Workspaces and labs',
                    'Espaces de travail et laboratoires',
                    'rocket',
                    deploy,
                ),
                { ...planner, id: 'foot-planner' },
                link(
                    'foot-products',
                    'Our products',
                    'Nos produits',
                    'grid',
                    '/en/products/',
                ),
            ],
        ),
        directory('foot-studio', 'Studio', 'Studio', 'building', '/en/about/', [
            link('foot-about', 'About us', 'À propos', 'people', '/en/about/'),
            link(
                'foot-work',
                'Explore our work',
                'Nos projets',
                'folder',
                '/en/work/',
            ),
            link(
                'foot-journal',
                'Studio journal',
                'Journal du studio',
                'pen',
                '/en/insights/',
            ),
            careersLink('footer'),
            link(
                'foot-method',
                'How we work',
                'Notre méthode',
                'compass',
                '/en/about/#method',
            ),
        ]),
        directory(
            'foot-resources',
            'Resources',
            'Ressources',
            'book',
            '/en/resources/',
            [
                link(
                    'foot-tools',
                    'Free tools',
                    'Outils gratuits',
                    'tool',
                    '/en/resources/#tools',
                ),
                link(
                    'foot-guides',
                    'Publications',
                    'Publications',
                    'booklet',
                    '/en/resources/#publications',
                ),
                link(
                    'foot-files',
                    'Free templates',
                    'Modèles gratuits',
                    'folder',
                    '/en/resources/#templates',
                ),
                link(
                    'foot-quiz',
                    'Identity discovery',
                    'Diagnostic d’identité',
                    'compass',
                    '/en/discover/',
                ),
                link(
                    'foot-paper',
                    'Letterhead designer',
                    'Créateur de papier à en-tête',
                    'palette',
                    '/en/letterhead/',
                ),
            ],
        ),
        directory(
            'foot-access',
            'Get in touch',
            'Nous contacter',
            'mail',
            '/en/contact/',
            [
                link(
                    'foot-contact',
                    'Start a project',
                    'Parlons de votre projet',
                    'mail',
                    '/en/contact/',
                ),
                link(
                    'foot-portal',
                    'Client portal',
                    'Portail client',
                    'shield',
                    '/office/#portal',
                ),
                link(
                    'foot-team',
                    'Team workspace',
                    'Espace équipe',
                    'grid',
                    '/office/',
                ),
            ],
        ),
    ],
    tagline: {
        en: 'Build for how you work.',
        fr: 'Conçu pour votre façon de travailler.',
    },
    cta: link(
        'cta',
        'Start a project',
        'Parlons de votre projet',
        'messages',
        '/en/contact/',
        'What would make work easier?',
        'Qu’est-ce qui faciliterait votre travail ?',
    ),
};
