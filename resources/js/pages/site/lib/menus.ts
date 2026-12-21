import type { Lang } from './model';

type Translation = Record<Lang, string>;
export type MenuLink = Translation & {
    id: string;
    href: string;
    icon: string;
    hidden: boolean;
    desc?: Translation;
};
export type MenuColumn = Translation & {
    id: string;
    href: string;
    icon: string;
    hidden?: boolean;
    links: MenuLink[];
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
    contact?: PublicContact;
    header: MenuGroup[];
    footer: MenuGroup[];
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
            'Brand & identity',
            'Marque et identité',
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
            'Websites, software & spaces',
            'Sites, logiciels et espaces',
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
                    'spaces',
                    'Ergonomic spaces',
                    'Espaces ergonomiques',
                    'armchair',
                    develop + '#offer-spaces',
                    'A measured layout and equipment list.',
                    'Un plan coté et une liste d’équipements.',
                ),
            ],
        ),
        column(
            'deploy',
            'Installation & training',
            'Installation et formation',
            'rocket',
            deploy,
            [
                link(
                    'launch',
                    'Launch & migration',
                    'Mise en ligne et migration',
                    'cloud',
                    deploy + '#offer-launch',
                    'Test a migration and plan the switch.',
                    'Testez la migration et planifiez la bascule.',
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
                    'A practical session and two weeks of support.',
                    'Un atelier pratique et deux semaines de suivi.',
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
                'Parler d’un projet',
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
    'Compare options',
    'Comparer les offres',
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
                    'Brand & identity',
                    'Marque et identité',
                    'compass',
                    discover,
                ),
                link(
                    'foot-develop',
                    'Websites, software & spaces',
                    'Sites, logiciels et espaces',
                    'layers',
                    develop,
                ),
                link(
                    'foot-deploy',
                    'Installation & training',
                    'Installation et formation',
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
                    'Parler d’un projet',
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
        en: 'We provide customisable digital solutions that help people work better.',
        fr: 'Nous proposons des solutions numériques personnalisables pour aider chacun à mieux travailler.',
    },
    cta: link(
        'cta',
        'Start a project',
        'Parler d’un projet',
        'messages',
        '/en/contact/',
        'What would make work easier for your team?',
        'Comment faciliter le travail de votre équipe ?',
    ),
};
