// @ts-nocheck-free port of prototype components/Interior.astro (generated, then edited by hand).
import React from 'react';
import { Glyph } from './Glyph';
import { ShortHero } from './ShortHero';
import { LibrarySample } from './LibrarySample';
import { downloads, downloadPath } from '../lib/resources';
import { money, offerDetailPath } from '../lib/model';
import { startingPrice } from '../lib/planner-estimate';
import { entries as defaults, useEntries } from '../lib/content';
import { editorial, type ServiceId } from '../lib/editorial';
import { siteImage } from '@/lib/media-slots';
export function Interior({ lang, path }: { lang: 'en' | 'fr'; path: string }) {
    const entries = useEntries();
    const story =
        entries.find((entry) => entry.kind === 'story')?.published ??
        defaults.find((entry) => entry.kind === 'story')!.published!;

    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    const href = (slug: string) => `/${lang}/${slug}/`;
    const brief = (id: ServiceId) => `${href('contact')}?service=${id}`;
    const number = (i: number) => String(i + 1).padStart(2, '0');
    const { services, work, insights } = editorial[lang];
    const routes = Object.fromEntries(
        Object.entries({ services, work, insights }).flatMap(([key, records]) =>
            records.map((item) => [item.id, href(key + '/' + item.id)]),
        ),
    );
    const [section, slug] = path.split('/');
    const service = services.find(
        (item) => section === 'services' && item.id === slug,
    );
    const project = work.find((item) => section === 'work' && item.id === slug);
    const insight = insights.find(
        (item) => section === 'insights' && item.id === slug,
    );
    const topics = {
        identity: t('Brand identity', 'Identité visuelle'),
        website: t('Websites', 'Sites web'),
        technology: t('Software', 'Logiciels'),
        environment: t('Workspaces', 'Espaces de travail'),
        unsure: t('Across services', 'Plusieurs services'),
    };
    const categories = [
        'identity',
        'website',
        'technology',
        'environment',
    ] as const;
    const filterIcons = {
        identity: 'palette',
        website: 'monitor',
        technology: 'code',
        environment: 'armchair',
    };
    const category = (item: (typeof work)[number]) =>
        item.id === 'library' ? 'website' : item.service;
    const serviceMarkers = {
        identity: t('Communicate clearly', 'Communiquer clairement'),
        technology: t('Improve daily work', 'Faciliter le quotidien'),
        environment: t('Get ready for use', 'Préparer la mise en service'),
    };
    const scopeFields = [
        {
            key: 'before',
            name: t('Before we begin', 'Avant de commencer'),
            icon: 'messages',
        },
        {
            key: 'deliverables',
            name: t('What you receive', 'Ce que vous recevez'),
            icon: 'hand',
        },
        {
            key: 'after',
            name: t('After handover', 'Après la livraison'),
            icon: 'support',
        },
    ] as const;
    const icon = (id: string) =>
        entries.find((e) => e.id === id)?.published?.icon;
    const insightTopic = {
        'brand-guide': 'identity',
        handoffs: 'technology',
        'shared-desk': 'environment',
    } as const;
    const relatedId =
        service?.id ??
        project?.service ??
        (insight && insightTopic[insight.id]);
    const relatedProject = work.find(
        (item) => item.service === relatedId && item.id !== 'library',
    );
    const relatedInsight = insights.find(
        (item) => insightTopic[item.id] === relatedId,
    );
    const relatedService = services.find((item) => item.id === relatedId);
    const headings: Record<string, [string, string, string]> = {
        services: [
            t('Services', 'Services'),
            t('Where do you need help?', 'Quel est votre besoin ?'),
            t(
                'Choose one service or combine several. We can work with your current brand, software or equipment, even if another team supplied it.',
                'Choisissez une prestation ou combinez-en plusieurs. Nous pouvons partir de votre identité, de vos logiciels ou de votre matériel, même si une autre équipe les a fournis.',
            ),
        ],
        work: [
            t('Design concepts', 'Concepts de design'),
            t('Explore our design concepts', 'Découvrez nos concepts'),
            t(
                'See how a school, a library, a grants team and a reception desk could work. Each example explains the problem, the design and how to test it.',
                'École, bibliothèque, gestion de subventions ou accueil. Chaque étude présente le besoin, la solution proposée et les essais avec les utilisateurs.',
            ),
        ],
        insights: [
            t('Articles', 'Articles'),
            t('Studio journal', 'Journal du studio'),
            t(
                'Short exercises to try with your team before you commission a redesign, change software or order equipment.',
                'Des exercices à essayer en équipe avant de revoir votre identité, de changer de logiciel ou de commander du matériel.',
            ),
        ],
        sectors: [
            t('Sectors', 'Secteurs'),
            t('Who we work with', 'Nos partenaires'),
            t(
                'A school office, a grants team and a reception desk each have a different rhythm. See how those differences shape the brief.',
                'Un secrétariat scolaire, une équipe qui gère des subventions et un service d’accueil ont chacun leur rythme. Ces différences orientent nos choix.',
            ),
        ],
        products: [
            t('Products', 'Produits'),
            t('In the workshop', 'Dans l’atelier'),
            t(
                'Two tools we’re developing for the people who build websites and prepare books for publication.',
                'Deux outils en développement pour celles et ceux qui créent des sites web et préparent des livres pour la publication.',
            ),
        ],
        about: [
            t('About Elcomware', 'À propos d’Elcomware'),
            t('We start with people.', 'Tout commence par les personnes.'),
            t(
                'Elcomware brings brand design, software engineering and ergonomics together in Lomé, Togo. We believe the tools people use every day should adapt to them.',
                'À Lomé, au Togo, Elcomware réunit identité visuelle, ingénierie logicielle et ergonomie. Nous pensons que les outils du quotidien doivent s’adapter aux personnes qui s’en servent.',
            ),
        ],
        privacy: [
            t('Site information', 'À propos du site'),
            t('Your information', 'Vos informations'),
            t(
                'Learn what the website does with the details you submit and the files you download.',
                'Découvrez comment le site utilise les informations transmises et les fichiers téléchargés.',
            ),
        ],
    };
    const stages = [
        {
            title: t('Discover', 'Découvrir'),
            action: t(
                'We observe one task from start to finish and agree on what needs to improve.',
                'Nous observons une tâche du début à la fin pour définir ensemble ce qui doit changer.',
            ),
            client: t(
                'Show us a document your team uses and tell us what people find confusing.',
                'Montrez-nous un document utilisé par votre équipe et indiquez ce que les lecteurs comprennent mal.',
            ),
            handover: t(
                'A written brief with priorities, constraints and a way to check success.',
                'Un cahier des charges qui précise les priorités, les contraintes et les critères de réussite.',
            ),
        },
        {
            title: t('Develop', 'Développer'),
            action: t(
                'Bring your own brief. We build a sample your team can try, from a working form to a full-size desk layout.',
                'Apportez votre propre cahier des charges. Nous réalisons un modèle à essayer, du formulaire en ligne au plan de bureau à taille réelle.',
            ),
            client: t(
                'Ask staff to try the sample, flag problems and approve the changes that matter most.',
                'Invitez vos équipes à essayer le prototype, à signaler les difficultés et à valider les changements prioritaires.',
            ),
            handover: t(
                'A tested design and a record of the decisions your team made.',
                'Un modèle testé et un relevé des décisions prises par votre équipe.',
            ),
        },
        {
            title: t('Deploy', 'Déployer'),
            action: t(
                'Already have a system or equipment? We can install it or train your team to use it.',
                'Vous disposez déjà du logiciel ou du matériel ? Nous pouvons l’installer ou former votre équipe à son utilisation.',
            ),
            client: t(
                'Arrange access, name the person responsible for upkeep and check the finished work with us.',
                'Organisez les accès, désignez un responsable du suivi et vérifiez le résultat avec nous.',
            ),
            handover: t(
                'The finished setup, editable files or equipment records, training and a maintenance guide.',
                'La solution installée, les fichiers modifiables ou les fiches du matériel, une formation et un guide d’entretien.',
            ),
        },
    ];
    const sectorNeeds = {
        library: t(
            'Make it simple to check opening hours, pick a session and reserve a place on a phone.',
            'Facilitez la recherche des horaires et la réservation d’une place sur téléphone.',
        ),
        school: t(
            'Help families find the right dates and documents, whether they visit the school office or read a message on a phone.',
            'Aidez les familles à repérer les dates et les pièces à fournir, au secrétariat comme sur leur téléphone.',
        ),
        ngo: t(
            'Let applicants follow a funding request while programme staff check documents and assign reviewers.',
            'Permettez aux candidats de suivre leur demande pendant que l’équipe vérifie les pièces et répartit les dossiers.',
        ),
        reception: t(
            'Make it easy to greet a visitor, check a booking and exchange paperwork at a desk shared across shifts.',
            'Facilitez l’accueil, la vérification des rendez-vous et la remise de documents au comptoir que se partagent plusieurs équipes.',
        ),
    };
    const privacyNotes = [
        [
            t('Submitting a project brief', 'Envoi d’une demande de projet'),
            t(
                'When you submit a project brief, the details you enter are saved as an enquiry for the team to review. Include only the information needed to describe your project.',
                'Lorsque vous envoyez une demande, les informations saisies sont enregistrées pour que l’équipe puisse étudier votre projet. Indiquez uniquement les éléments utiles à votre demande.',
            ),
        ],
        [
            t('Contact preferences', 'Préférences de contact'),
            t(
                'Your chosen contact method tells the team how you prefer to be contacted. Avoid entering unnecessary confidential information.',
                'Le mode de contact choisi indique à l’équipe comment vous préférez être contacté. Évitez de transmettre des informations confidentielles inutiles.',
            ),
        ],
        [
            t('Downloading a brief', 'Téléchargement de la demande'),
            t(
                'If you download a copy, it contains the details you entered. You control that file. Remove it from your downloads after use on a shared device.',
                'La copie téléchargée contient les données saisies. Sur un appareil partagé, supprimez le fichier après utilisation.',
            ),
        ],
        [
            t('Browser settings', 'Réglages du navigateur'),
            t(
                'The site can remember your display preference in this browser. To reset it, clear the site data in your browser settings.',
                'Ce site peut mémoriser votre préférence d’affichage dans ce navigateur. Pour la réinitialiser, effacez les données du site dans les réglages du navigateur.',
            ),
        ],
    ];
    const heading = headings[section];
    const headingIcons: Record<string, string> = {
        services: 'layers',
        work: 'briefcase',
        insights: 'book',
        sectors: 'building',
        products: 'tool',
        about: 'people',
        privacy: 'shield',
    };
    const updated = (id: string) =>
        entries.find((e) => e.id === id)?.updated ??
        defaults.find((e) => e.id === id)!.updated;
    const displayDate = (id: string) =>
        new Intl.DateTimeFormat(lang === 'en' ? 'en-GB' : 'fr-TG', {
            dateStyle: 'long',
            timeZone: 'Africa/Lome',
        }).format(new Date(updated(id)));
    const articles = [...insights].sort((a, b) =>
        updated(b.id).localeCompare(updated(a.id)),
    );
    const letterhead = insight?.id === 'brand-guide';
    const tools = {
        identity: {
            slug: 'discover',
            icon: 'compass',
            name: t('Identity discovery', 'Diagnostic d’identité'),
            file: 'identity-profile',
        },
        technology: {
            slug: 'develop',
            icon: 'tree',
            name: t('Workflow planner', 'Planificateur de processus'),
            file: 'workflow-plan',
        },
        environment: {
            slug: 'deploy',
            icon: 'rocket',
            name: t('Launch readiness check', 'Vérification avant lancement'),
            file: 'launch-check',
        },
    };
    const free = t('Free tool', 'Outil gratuit');
    const tool = tools[relatedId ?? 'identity'];
    const attachment =
        downloads.find(
            (item) => item.id === (letterhead ? 'letterhead' : tool.file),
        ) ?? downloads[2];
    const pagePhoto = (id: string) => {
        const src = asset(id);
        return src.endsWith('-1024.webp')
            ? [640, 1024, 1536]
                  .map(
                      (width) =>
                          src.replace('-1024.', '-' + width + '.') +
                          ' ' +
                          width +
                          'w',
                  )
                  .join(', ')
            : undefined;
    };
    const detail = service ?? project ?? insight;
    const backLabel = service
        ? t('All services', 'Tous les services')
        : project
          ? t('Back to projects', 'Retour aux projets')
          : t('All articles', 'Tous les articles');
    const start = t('Start a project', 'Présenter un projet');
    const concept = t('Design concept', 'Concept de design');
    const offersFor = (serviceId: string) =>
        entries.filter(
            (entry) =>
                entry.kind === 'offer' &&
                entry.published?.service === serviceId,
        );
    const packages = service ? offersFor(service.id) : [];
    const asset = (id: string) => {
        const cover = entries.find((e) => e.id === id)?.published?.cover?.url;
        if (cover) return cover;
        const key =
            entries.find((entry) => entry.id === id)?.published?.image ?? id;
        if (['kit', 'console', 'atelier'].includes(key)) return siteImage(key);
        return siteImage(key, 1024);
    };
    return (
        <>
            <div
                className="wrap inside"
                data-interior={path}
                data-topics={JSON.stringify(topics)}
                data-concept={concept}
                data-routes={JSON.stringify(routes)}
            >
                {!detail && heading && (
                    <ShortHero
                        eyebrow={heading[0]}
                        title={heading[1]}
                        description={heading[2]}
                        icon={headingIcons[section]}
                    >
                        {path === 'insights' && (
                            <a
                                className="journal-link"
                                href={href('resources')}
                            >
                                <Glyph name="folder" size={18} />
                                {t(
                                    'Find publications and free templates',
                                    'Accéder aux publications et modèles gratuits',
                                )}
                            </a>
                        )}
                    </ShortHero>
                )}

                {path === 'services' && (
                    <div className="service-choices" data-list="service">
                        {services.map((item) => (
                            <a
                                className="service-choice"
                                href={href('services/' + item.id)}
                                data-entry={item.id}
                            >
                                <div className="frame">
                                    <img
                                        src={asset(item.id)}
                                        srcSet={pagePhoto(item.id)}
                                        sizes="(max-width: 46rem) 92vw, 30vw"
                                        alt=""
                                        width="1024"
                                        height="1024"
                                    />
                                </div>
                                <div className="choice-info">
                                    <span className="glyph" data-glyph>
                                        <Glyph name={icon(item.id)} size={26} />
                                    </span>
                                    <h2>{item.title}</h2>
                                    <p>{item.intro}</p>
                                    <span className="go">
                                        {t(
                                            'See what’s included',
                                            'Voir les prestations',
                                        )}
                                        <Glyph name="arrow" size={17} />
                                    </span>
                                </div>
                            </a>
                        ))}
                    </div>
                )}

                {path === 'services' && (
                    <section className="service-index-next">
                        <div className="compare">
                            <a className="text-link" href={href('work')}>
                                <Glyph name="briefcase" size={20} />
                                {t(
                                    'Explore our design concepts',
                                    'Découvrez nos concepts',
                                )}
                            </a>
                            <a className="text-link" href={href('products')}>
                                {t(
                                    'Explore products in development',
                                    'Produits en développement',
                                )}
                            </a>
                        </div>
                        <div className="toolbox">
                            <h2>
                                {t(
                                    'Try a free tool',
                                    'Essayez un outil gratuit',
                                )}
                            </h2>
                            {Object.values(tools).map((entry) => (
                                <a
                                    className="tool-link"
                                    href={href(entry.slug)}
                                >
                                    <Glyph name={entry.icon} size={22} />
                                    <span>{entry.name}</span>
                                    <Glyph name="arrow" size={18} />
                                </a>
                            ))}
                        </div>
                    </section>
                )}
                {path === 'work' && (
                    <section
                        aria-label={t('Project index', 'Catalogue des projets')}
                        data-work-index
                    >
                        <div
                            className="filters"
                            role="group"
                            aria-label={t(
                                'Filter by project type',
                                'Filtrer par type de projet',
                            )}
                            hidden
                        >
                            <button
                                type="button"
                                data-filter="all"
                                aria-pressed="true"
                            >
                                <Glyph name="grid" size={18} />{' '}
                                {t('All projects', 'Tous les projets')}
                            </button>
                            {categories.map((key) => (
                                <button
                                    type="button"
                                    data-filter={key}
                                    aria-pressed="false"
                                >
                                    <Glyph name={filterIcons[key]} size={18} />{' '}
                                    {topics[key]}
                                </button>
                            ))}
                        </div>
                        <p
                            role="status"
                            className="visually-hidden"
                            data-total
                            data-label={t(
                                'Projects shown',
                                'Nombre de projets affichés',
                            )}
                        ></p>
                        <div className="tiles" data-list="work">
                            {work.map((item, i) => (
                                <a
                                    className="tile"
                                    href={href('work/' + item.id)}
                                    data-project={item.id}
                                    data-entry={item.id}
                                    data-sector={item.sector}
                                    data-service={category(item)}
                                >
                                    <div className="frame">
                                        <img
                                            src={asset(item.id)}
                                            srcSet={pagePhoto(item.id)}
                                            sizes="(max-width: 46rem) 92vw, 50vw"
                                            alt=""
                                            width="1024"
                                            height="1024"
                                            loading={i < 2 ? 'eager' : 'lazy'}
                                        />
                                        {item.id === 'library' && (
                                            <LibrarySample lang={lang} />
                                        )}
                                    </div>
                                    <p className="eyebrow">
                                        <span className="glyph" data-glyph>
                                            <Glyph
                                                name={icon(item.id)}
                                                size={21}
                                            />
                                        </span>
                                        <span data-label-topic>
                                            {topics[category(item)]}
                                        </span>
                                    </p>
                                    <h2>{item.title}</h2>
                                    <p>{item.intro}</p>
                                    <span className="go">
                                        {t('View concept', 'Voir l’étude')}
                                    </span>
                                </a>
                            ))}
                        </div>
                        <p role="status" data-work-empty hidden>
                            {t(
                                'No projects match this filter.',
                                'Aucun projet ne correspond à ce filtre.',
                            )}
                        </p>
                    </section>
                )}

                {path === 'insights' && (
                    <section
                        aria-label={t(
                            'Journal articles',
                            'Articles du journal',
                        )}
                        data-insights
                        data-list="article"
                    >
                        <div className="search-tools" hidden>
                            <label htmlFor="find-guide">
                                {t('Search articles', 'Rechercher un article')}
                            </label>
                            <div className="query">
                                <svg
                                    aria-hidden="true"
                                    viewBox="0 0 24 24"
                                    width="21"
                                    height="21"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.8"
                                >
                                    <circle cx="10" cy="10" r="7" />
                                    <path d="m15 15 6 6" />
                                </svg>
                                <input
                                    type="search"
                                    id="find-guide"
                                    placeholder={t(
                                        'Try “desk” or “letter”',
                                        'Essayez « bureau » ou « lettre »',
                                    )}
                                />
                            </div>
                            <p
                                role="status"
                                className="count"
                                data-total
                                data-label={t(
                                    'Articles found',
                                    'Articles trouvés',
                                )}
                            ></p>
                        </div>
                        {articles.map((item, i) => (
                            <a
                                className="reading"
                                href={href('insights/' + item.id)}
                                data-article={item.id}
                                data-entry={item.id}
                                data-body={item.sections
                                    .map(
                                        (part) =>
                                            part.heading + ' ' + part.body,
                                    )
                                    .join(' ')}
                            >
                                <div className="frame">
                                    <img
                                        src={asset(item.id)}
                                        srcSet={pagePhoto(item.id)}
                                        sizes="(max-width: 46rem) 92vw, 48vw"
                                        alt=""
                                        width="1024"
                                        height="1024"
                                        loading={i === 0 ? 'eager' : 'lazy'}
                                    />
                                </div>
                                <div>
                                    <p className="eyebrow">
                                        <span className="glyph" data-glyph>
                                            <Glyph
                                                name={icon(item.id)}
                                                size={22}
                                            />
                                        </span>
                                        <span data-label-topic>
                                            {topics[insightTopic[item.id]]}
                                        </span>
                                        <time
                                            dateTime={updated(item.id)}
                                            data-date={updated(item.id)}
                                        >
                                            {displayDate(item.id)}
                                        </time>
                                    </p>
                                    <h2>{item.title}</h2>
                                    <p>{item.intro}</p>
                                    <span className="go">
                                        {t('Read article', 'Lire l’article')}
                                    </span>
                                </div>
                            </a>
                        ))}
                        <div data-empty hidden>
                            <h2>
                                {t('No articles found', 'Aucun article trouvé')}
                            </h2>
                            <p>
                                {t(
                                    'Try a shorter search or clear the filter.',
                                    'Essayez un autre terme ou effacez la recherche.',
                                )}
                            </p>
                            <button
                                type="button"
                                className="btn outline"
                                data-clear
                            >
                                {t('Clear search', 'Effacer la recherche')}
                            </button>
                        </div>
                    </section>
                )}

                {path === 'sectors' &&
                    work.map((item, i) => (
                        <section className="row">
                            <div>
                                <div className="eyebrow">
                                    <span className="glyph">
                                        <Glyph
                                            name={filterIcons[category(item)]}
                                            size={24}
                                        />
                                    </span>
                                    <span className="sequence">
                                        {number(i)}
                                    </span>
                                    {topics[category(item)]}
                                </div>
                                <h2>{item.sector}</h2>
                            </div>
                            <div>
                                <p>{sectorNeeds[item.id]}</p>
                                <a
                                    className="go"
                                    data-sector-work={item.id}
                                    href={href('work/' + item.id)}
                                >
                                    {item.title} · {concept}
                                </a>
                            </div>
                        </section>
                    ))}

                {path === 'products' &&
                    ['Studiora', 'BookSmith'].map((name) => (
                        <section className="product" id={name.toLowerCase()}>
                            <div className="product-visual" aria-hidden="true">
                                {name === 'Studiora' ? (
                                    <LibrarySample lang={lang} />
                                ) : (
                                    <div className="book-spread">
                                        <div className="cover">
                                            <span>Aa</span>
                                            <i></i>
                                        </div>
                                        <div className="page">
                                            <b>A</b>
                                            <i></i>
                                            <i></i>
                                        </div>
                                    </div>
                                )}
                            </div>
                            <div>
                                <div className="eyebrow">
                                    <span className="glyph">
                                        <Glyph
                                            name={
                                                name === 'Studiora'
                                                    ? 'panels'
                                                    : 'book'
                                            }
                                            size={24}
                                        />
                                    </span>
                                    {name === 'Studiora'
                                        ? t('Web design', 'Création web')
                                        : t('Publishing', 'Édition')}
                                </div>
                                <h2>{name}</h2>
                                <p>
                                    {name === 'Studiora'
                                        ? t(
                                              'Design a website visually, arrange each section and check the layout on different screens before handing it over.',
                                              'Concevez un site visuellement, organisez ses sections et vérifiez le rendu sur différents écrans avant la livraison.',
                                          )
                                        : t(
                                              'Prepare a manuscript for publication and work on its cover and interior pages together.',
                                              'Préparez un manuscrit pour sa publication et travaillez à la fois sur sa couverture et ses pages intérieures.',
                                          )}
                                </p>
                                <span>
                                    {t('In development', 'En développement')}
                                </span>
                                <a
                                    className="go"
                                    href={href(
                                        name === 'Studiora'
                                            ? 'work/library'
                                            : 'resources',
                                    )}
                                >
                                    {name === 'Studiora'
                                        ? t(
                                              'Explore a website concept',
                                              'Découvrir une maquette de site',
                                          )
                                        : t(
                                              'Browse free publications',
                                              'Consulter les publications gratuites',
                                          )}
                                </a>
                            </div>
                        </section>
                    ))}

                {path === 'about' && (
                    <section className="row" data-story>
                        <div className="story-title">
                            <span className="glyph" data-glyph>
                                <Glyph name={story.icon} size={32} />
                            </span>
                            <h2>{story[lang].title}</h2>
                            <div className="frame">
                                <img
                                    src={asset('story')}
                                    alt=""
                                    width="1024"
                                    height="1024"
                                />
                            </div>
                        </div>
                        <div>
                            <p>{story[lang].summary}</p>
                            <p className="copy">{story[lang].body}</p>
                        </div>
                    </section>
                )}

                {path === 'about' && (
                    <section className="method" id="method">
                        <p className="eyebrow">
                            {t('Our method', 'Notre méthode')}
                        </p>
                        <h2>
                            {t(
                                'Where can we join your team?',
                                'Où pouvons-nous vous aider ?',
                            )}
                        </h2>
                        <p className="method-note">
                            {t(
                                'Each service stands on its own. Bring us an idea, an approved plan or a system you already use.',
                                'Chaque prestation est indépendante. Venez avec une idée, un projet validé ou un outil que vous utilisez déjà.',
                            )}
                        </p>
                    </section>
                )}
                {path === 'about' &&
                    stages.map((stage, i) => (
                        <section className="row stage">
                            <div>
                                <p className="eyebrow">
                                    <span className="glyph">
                                        <Glyph
                                            name={icon(services[i].id)}
                                            size={24}
                                        />
                                    </span>
                                    {serviceMarkers[services[i].id]}
                                </p>
                                <h2>{stage.title}</h2>
                                <a
                                    className="go"
                                    href={href('services/' + services[i].id)}
                                >
                                    {t(
                                        'Explore options',
                                        'Voir les prestations',
                                    )}
                                </a>
                            </div>
                            <div>
                                <p>{stage.action}</p>
                                <dl>
                                    <dt>{t('Your role', 'Votre rôle')}</dt>
                                    <dd>{stage.client}</dd>
                                    <dt>
                                        {t(
                                            'What you receive',
                                            'Ce que vous recevez',
                                        )}
                                    </dt>
                                    <dd>{stage.handover}</dd>
                                </dl>
                                <a
                                    className="tool-link"
                                    data-free-tool
                                    href={href(tools[services[i].id].slug)}
                                >
                                    <Glyph
                                        name={tools[services[i].id].icon}
                                        size={21}
                                    />
                                    <span>
                                        <small>{free}</small>
                                        {tools[services[i].id].name}
                                    </span>
                                    <Glyph name="arrow" size={18} />
                                </a>
                            </div>
                        </section>
                    ))}

                {path === 'privacy' && (
                    <>
                        {privacyNotes.map(([title, description], i) => (
                            <section className="row privacy-note">
                                <div>
                                    <span className="glyph">
                                        <Glyph
                                            name={
                                                [
                                                    'file',
                                                    'shield',
                                                    'cloud',
                                                    'settings',
                                                ][i]
                                            }
                                            size={24}
                                        />
                                    </span>
                                    <h2>{title}</h2>
                                </div>
                                <p>{description}</p>
                            </section>
                        ))}
                        <a className="btn outline" href={href('contact')}>
                            {t('Return to the form', 'Revenir au formulaire')}
                        </a>
                    </>
                )}

                {detail && relatedId && (
                    <>
                        <section data-unavailable hidden>
                            <h2 role="heading" aria-level={1}>
                                {t(
                                    'This page is no longer available.',
                                    'Cette page n’est plus disponible.',
                                )}
                            </h2>
                            <a href={href(section)} className="btn">
                                {backLabel}
                            </a>
                        </section>
                        <article data-detail={detail.id}>
                            <a
                                className="return"
                                data-return-work={project && category(project)}
                                href={href(section)}
                            >
                                <Glyph name="arrow" size={17} /> {backLabel}
                            </a>
                            <header className="paired">
                                <div>
                                    <p className="eyebrow">
                                        <span className="glyph" data-glyph>
                                            <Glyph
                                                name={icon(detail.id)}
                                                size={27}
                                            />
                                        </span>
                                        <span data-label-topic>
                                            {project
                                                ? topics[category(project)]
                                                : insight
                                                  ? topics[relatedId]
                                                  : serviceMarkers[relatedId]}
                                        </span>
                                    </p>
                                    <h1>{detail.title}</h1>
                                    <p className="summary">{detail.intro}</p>
                                    {insight && (
                                        <time
                                            dateTime={updated(insight.id)}
                                            data-date={updated(insight.id)}
                                        >
                                            {displayDate(insight.id)}
                                        </time>
                                    )}
                                    {!insight && (
                                        <div className="service-actions">
                                            {service && (
                                                <a
                                                    className="btn"
                                                    data-options
                                                    href="#package"
                                                    hidden={!packages.length}
                                                >
                                                    {t(
                                                        'Explore options',
                                                        'Voir les prestations',
                                                    )}{' '}
                                                    <Glyph
                                                        name="layers"
                                                        size={18}
                                                    />
                                                </a>
                                            )}
                                            <a
                                                className={
                                                    service ? 'go' : 'btn'
                                                }
                                                data-contact-action
                                                href={brief(relatedId)}
                                            >
                                                {start}
                                            </a>
                                        </div>
                                    )}
                                </div>
                                <div className="detail-art">
                                    <div className="frame">
                                        <img
                                            src={asset(detail.id)}
                                            srcSet={pagePhoto(detail.id)}
                                            sizes="(max-width: 46rem) 92vw, 46vw"
                                            alt=""
                                            width="1024"
                                            height="1024"
                                            fetchPriority="high"
                                        />
                                        {detail.id === 'library' && (
                                            <LibrarySample lang={lang} />
                                        )}
                                    </div>
                                    {!insight && (
                                        <a
                                            className="tool-link"
                                            data-free-tool
                                            href={href(tool.slug)}
                                        >
                                            <Glyph name={tool.icon} size={24} />
                                            <span>
                                                <small>{free}</small>
                                                {tool.name}
                                            </span>
                                            <Glyph name="arrow" size={20} />
                                        </a>
                                    )}
                                </div>
                            </header>
                            {service && (
                                <section
                                    className="catalog"
                                    id="package"
                                    data-example
                                    hidden={!packages.length}
                                >
                                    <div className="catalog-heading">
                                        <h2>
                                            {t(
                                                'What’s included',
                                                'Les prestations',
                                            )}
                                        </h2>
                                        <p>
                                            {t(
                                                'Choose the service you need. Open an offer to see what we provide before and after delivery.',
                                                'Choisissez la prestation qui vous convient. Ouvrez une offre pour voir ce qui est prévu avant et après la livraison.',
                                            )}
                                        </p>
                                    </div>
                                    <div className="packages" data-packages>
                                        {packages.map(({ id, published }) => {
                                            if (!published) return null;
                                            const copy = published[lang];
                                            const price = startingPrice(
                                                published.price,
                                            );
                                            const hasScope = scopeFields.some(
                                                ({ key }) => copy[key]?.trim(),
                                            );
                                            return (
                                                <details id={id} data-package>
                                                    <summary>
                                                        <span
                                                            className="glyph"
                                                            data-glyph
                                                        >
                                                            <Glyph
                                                                name={
                                                                    published.icon
                                                                }
                                                                size={27}
                                                            />
                                                        </span>
                                                        <h3>{copy.title}</h3>
                                                        <span
                                                            data-offer-summary
                                                        >
                                                            {copy.summary}
                                                        </span>
                                                        <span className="toggle-offer">
                                                            <span className="when-closed">
                                                                {t(
                                                                    'View details',
                                                                    'Voir le détail',
                                                                )}
                                                            </span>
                                                            <span className="when-open">
                                                                {t(
                                                                    'Hide details',
                                                                    'Masquer le détail',
                                                                )}
                                                            </span>
                                                            <Glyph
                                                                name="down"
                                                                size={18}
                                                            />
                                                        </span>
                                                    </summary>
                                                    <div className="offer-details">
                                                        <dl
                                                            className="offer-scope"
                                                            hidden={!hasScope}
                                                        >
                                                            {scopeFields.map(
                                                                ({
                                                                    key,
                                                                    name,
                                                                    icon,
                                                                }) => (
                                                                    <div
                                                                        data-scope-field={
                                                                            key
                                                                        }
                                                                        hidden={
                                                                            !copy[
                                                                                key
                                                                            ]?.trim()
                                                                        }
                                                                    >
                                                                        <dt>
                                                                            <Glyph
                                                                                name={
                                                                                    icon
                                                                                }
                                                                                size={
                                                                                    20
                                                                                }
                                                                            />
                                                                            {
                                                                                name
                                                                            }
                                                                        </dt>
                                                                        <dd>
                                                                            {
                                                                                copy[
                                                                                    key
                                                                                ]
                                                                            }
                                                                        </dd>
                                                                    </div>
                                                                ),
                                                            )}
                                                        </dl>
                                                        <details
                                                            className="inclusions"
                                                            open={!hasScope}
                                                            hidden={
                                                                !copy.body.trim()
                                                            }
                                                        >
                                                            <summary>
                                                                {t(
                                                                    'Full list of inclusions',
                                                                    'Détail des éléments inclus',
                                                                )}{' '}
                                                                <Glyph
                                                                    name="down"
                                                                    size={17}
                                                                />
                                                            </summary>
                                                            <ul data-inclusions>
                                                                {copy.body
                                                                    .split('\n')
                                                                    .filter(
                                                                        (
                                                                            line,
                                                                        ) =>
                                                                            line.trim(),
                                                                    )
                                                                    .map(
                                                                        (
                                                                            line,
                                                                        ) => (
                                                                            <li>
                                                                                {
                                                                                    line
                                                                                }
                                                                            </li>
                                                                        ),
                                                                    )}
                                                            </ul>
                                                        </details>
                                                        <a
                                                            data-offer-detail
                                                            className="go"
                                                            href={
                                                                offerDetailPath(
                                                                    lang,
                                                                    id,
                                                                    copy.title,
                                                                ) ?? undefined
                                                            }
                                                            hidden={
                                                                !offerDetailPath(
                                                                    lang,
                                                                    id,
                                                                    copy.title,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'View full offer',
                                                                'Voir la prestation',
                                                            )}
                                                            <Glyph
                                                                name="arrow"
                                                                size={16}
                                                            />
                                                        </a>
                                                        <div className="offer-next">
                                                            <div className="package-price">
                                                                <span
                                                                    data-amount-label
                                                                    hidden={
                                                                        price ===
                                                                        null
                                                                    }
                                                                >
                                                                    {t(
                                                                        'Indicative starting price',
                                                                        'Tarif de départ indicatif',
                                                                    )}
                                                                </span>
                                                                <strong
                                                                    data-offer-amount
                                                                    data-money={
                                                                        price ??
                                                                        undefined
                                                                    }
                                                                    hidden={
                                                                        price ===
                                                                        null
                                                                    }
                                                                >
                                                                    {price ===
                                                                    null
                                                                        ? ''
                                                                        : money(
                                                                              price,
                                                                          )}
                                                                </strong>
                                                                <span
                                                                    data-quote-label
                                                                    hidden={
                                                                        price !==
                                                                        null
                                                                    }
                                                                >
                                                                    {t(
                                                                        'Quote needed',
                                                                        'Sur devis',
                                                                    )}
                                                                </span>
                                                            </div>
                                                            <a
                                                                className="btn"
                                                                href={
                                                                    brief(
                                                                        service.id,
                                                                    ) +
                                                                    '&offers=' +
                                                                    encodeURIComponent(
                                                                        id,
                                                                    )
                                                                }
                                                            >
                                                                {t(
                                                                    'Include in my brief',
                                                                    'Ajouter à ma demande',
                                                                )}
                                                                <Glyph
                                                                    name="arrow"
                                                                    size={18}
                                                                />
                                                            </a>
                                                        </div>
                                                    </div>
                                                </details>
                                            );
                                        })}
                                    </div>
                                </section>
                            )}
                            {project && (
                                <p className="notice">
                                    {t(
                                        'This design study uses a fictional brief. It proposes a solution for discussion.',
                                        'Cette étude repose sur une demande fictive. Elle propose une solution à discuter.',
                                    )}
                                </p>
                            )}
                            {insight ? (
                                <div className="story">
                                    {insight.sections.map((part, i) => (
                                        <section>
                                            <span
                                                className="ordinal"
                                                aria-hidden="true"
                                            >
                                                {number(i)}
                                            </span>
                                            <div>
                                                <h2>{part.heading}</h2>
                                                <p>{part.body}</p>
                                            </div>
                                        </section>
                                    ))}
                                </div>
                            ) : (
                                <>
                                    <section
                                        className="row"
                                        data-block="context"
                                    >
                                        <h2>
                                            {service
                                                ? t(
                                                      'Where we start',
                                                      'Le point de départ',
                                                  )
                                                : t('The challenge', 'Le défi')}
                                        </h2>
                                        <p className="copy" data-part="0">
                                            {service?.problem ??
                                                project?.challenge}
                                        </p>
                                    </section>
                                    {project && (
                                        <section
                                            className="row"
                                            data-block="approach"
                                        >
                                            <h2>
                                                {t(
                                                    'The approach',
                                                    'La démarche',
                                                )}
                                            </h2>
                                            <p className="copy" data-part="1">
                                                {project.approach}
                                            </p>
                                        </section>
                                    )}
                                    <section className="row" data-block="scope">
                                        <h2>
                                            {service
                                                ? t(
                                                      'What we deliver',
                                                      'Les livrables',
                                                  )
                                                : t(
                                                      'The proposal',
                                                      'La proposition',
                                                  )}
                                        </h2>
                                        <ul data-scope>
                                            {(
                                                service?.deliverables ??
                                                project?.details
                                            )?.map((item) => (
                                                <li>{item}</li>
                                            ))}
                                        </ul>
                                    </section>
                                    <section
                                        className="row"
                                        data-block="hand-off"
                                    >
                                        <h2>
                                            {service
                                                ? t(
                                                      'Handover',
                                                      'La prise en main',
                                                  )
                                                : t(
                                                      'How to test it',
                                                      'Comment tester la solution',
                                                  )}
                                        </h2>
                                        <p
                                            className="copy"
                                            data-part={project ? 2 : 1}
                                        >
                                            {service?.handover ?? project?.test}
                                        </p>
                                    </section>
                                </>
                            )}
                            {insight && (
                                <aside className="related-resources">
                                    <div>
                                        <h2>
                                            {letterhead
                                                ? t(
                                                      'Try it on your next letter',
                                                      'Testez votre prochain courrier',
                                                  )
                                                : tool.name}
                                        </h2>
                                        <p className="description">
                                            {letterhead
                                                ? t(
                                                      'Start with an editable letterhead or design one online. The guide includes a checklist for the first printout.',
                                                      'Partez du modèle modifiable ou créez un en-tête en ligne. Le guide vous aide à vérifier votre premier tirage.',
                                                  )
                                                : attachment[lang].text}
                                        </p>
                                    </div>
                                    <div className="resources-links">
                                        <a
                                            href={downloadPath(
                                                attachment,
                                                lang,
                                            )}
                                            download
                                        >
                                            <Glyph name="cloud" size={19} />
                                            <span>
                                                {attachment[lang].action}{' '}
                                                <small lang="en">
                                                    {attachment.format.toUpperCase()}
                                                </small>
                                            </span>
                                        </a>
                                        {letterhead && (
                                            <a
                                                href={downloadPath(
                                                    downloads[0],
                                                    lang,
                                                )}
                                                download
                                            >
                                                <Glyph
                                                    name="booklet"
                                                    size={19}
                                                />
                                                <span>
                                                    {downloads[0][lang].action}{' '}
                                                    <small lang="en">PDF</small>
                                                </span>
                                            </a>
                                        )}
                                        <a
                                            data-free-tool
                                            href={href(
                                                letterhead
                                                    ? 'letterhead'
                                                    : tool.slug,
                                            )}
                                        >
                                            <Glyph
                                                name={
                                                    letterhead
                                                        ? 'pen'
                                                        : tool.icon
                                                }
                                                size={19}
                                            />
                                            {letterhead
                                                ? t(
                                                      'Design online',
                                                      'Créer en ligne',
                                                  )
                                                : t(
                                                      'Open the free tool',
                                                      'Ouvrir l’outil gratuit',
                                                  )}
                                        </a>
                                        <a href={href('resources')}>
                                            <Glyph name="folder" size={19} />
                                            {t(
                                                'All free resources',
                                                'Toutes les ressources gratuites',
                                            )}
                                        </a>
                                    </div>
                                </aside>
                            )}
                            <nav
                                className="related"
                                aria-label={t(
                                    'Related pages',
                                    'Pages associées',
                                )}
                            >
                                {!service && relatedService && (
                                    <a
                                        data-related="service"
                                        href={href('services/' + relatedId)}
                                    >
                                        <span className="eyebrow">
                                            <span className="glyph" data-glyph>
                                                <Glyph
                                                    name={icon(
                                                        relatedService.id,
                                                    )}
                                                    size={20}
                                                />
                                            </span>
                                            Service
                                        </span>
                                        <span className="go">
                                            {relatedService.title}
                                        </span>
                                    </a>
                                )}
                                {!project && relatedProject && (
                                    <a
                                        data-related="work"
                                        href={href('work/' + relatedProject.id)}
                                    >
                                        <span className="eyebrow">
                                            <span className="glyph" data-glyph>
                                                <Glyph
                                                    name={icon(
                                                        relatedProject.id,
                                                    )}
                                                    size={20}
                                                />
                                            </span>
                                            {concept}
                                        </span>
                                        <span className="go">
                                            {relatedProject.title}
                                        </span>
                                    </a>
                                )}
                                {!insight && relatedInsight && (
                                    <a
                                        data-related="article"
                                        href={href(
                                            'insights/' + relatedInsight.id,
                                        )}
                                    >
                                        <span className="eyebrow">
                                            <span className="glyph" data-glyph>
                                                <Glyph
                                                    name={icon(
                                                        relatedInsight.id,
                                                    )}
                                                    size={20}
                                                />
                                            </span>
                                            Article
                                        </span>
                                        <span className="go">
                                            {relatedInsight.title}
                                        </span>
                                    </a>
                                )}
                            </nav>
                        </article>
                    </>
                )}
            </div>
        </>
    );
}
