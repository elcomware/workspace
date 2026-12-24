// @ts-nocheck-free port of prototype components/Interior.astro (generated, then edited by hand).
import { useT } from '@/lib/i18n';
import { publicFormats } from '../lib/localeConfig';
import React from 'react';
import { Glyph } from './Glyph';
import { ShortHero } from './ShortHero';
import { LibrarySample } from './LibrarySample';
import { WorkspaceCaseTeaser } from './WorkspaceProof';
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

    const { t } = useT();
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
        identity: t('Brand identity'),
        website: t('Websites'),
        technology: t('Software'),
        environment: t('Workspaces'),
        unsure: t('Across services'),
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
        identity: t('Communicate clearly'),
        technology: t('Improve daily work'),
        environment: t('Get ready for use'),
    };
    const scopeFields = [
        {
            key: 'before',
            name: t('Before we begin'),
            icon: 'messages',
        },
        {
            key: 'deliverables',
            name: t('What you receive'),
            icon: 'hand',
        },
        {
            key: 'after',
            name: t('After handover'),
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
            t('Services'),
            t('Where do you need help?'),
            t(
                'Choose one service or combine several. We can work with your current brand, software or equipment, even if another team supplied it.',
            ),
        ],
        work: [
            t('Explore our work'),
            t('Our work and concepts'),
            t(
                'See work we have built ourselves, followed by illustrative studies of how different teams could work.',
            ),
        ],
        insights: [
            t('Articles'),
            t('Studio journal'),
            t(
                'Short exercises to try with your team before you commission a redesign, change software or order equipment.',
            ),
        ],
        sectors: [
            t('Sectors'),
            t('Who we work with'),
            t(
                'A school office, a grants team and a reception desk each have a different rhythm. See how those differences shape the brief.',
            ),
        ],
        products: [
            t('Products'),
            t('In the workshop'),
            t(
                'Two tools we’re developing for the people who build websites and prepare books for publication.',
            ),
        ],
        about: [
            t('About Elcomware'),
            t('We start with people.'),
            t(
                'Elcomware brings brand design, software engineering and ergonomics together in Lomé, Togo. We believe the tools people use every day should adapt to them.',
            ),
        ],
        privacy: [
            t('Site information'),
            t('Your information'),
            t(
                'Learn what the website does with the details you submit and the files you download.',
            ),
        ],
    };
    const stages = [
        {
            title: t('Understand your needs'),
            action: t(
                'We observe one task from start to finish and agree on what needs to improve.',
            ),
            client: t(
                'Show us a document your team uses and tell us what people find confusing.',
            ),
            handover: t(
                'A written brief with priorities, constraints and a way to check success.',
            ),
        },
        {
            title: t('Build your solution'),
            action: t(
                'Bring your own brief. We build a sample your team can try, from a working form to a full-size desk layout.',
            ),
            client: t(
                'Ask staff to try the sample, flag problems and approve the changes that matter most.',
            ),
            handover: t(
                'A tested design and a record of the decisions your team made.',
            ),
        },
        {
            title: t('Put it to work'),
            action: t(
                'Already have a system or equipment? We can install it or train your team to use it.',
            ),
            client: t(
                'Arrange access, name the person responsible for upkeep and check the finished work with us.',
            ),
            handover: t(
                'The finished setup, editable files or equipment records, training and a maintenance guide.',
            ),
        },
    ];
    const sectorNeeds = {
        library: t(
            'Make it simple to check opening hours, pick a session and reserve a place on a phone.',
        ),
        school: t(
            'Help families find the right dates and documents, whether they visit the school office or read a message on a phone.',
        ),
        ngo: t(
            'Let applicants follow a funding request while programme staff check documents and assign reviewers.',
        ),
        reception: t(
            'Make it easy to greet a visitor, check a booking and exchange paperwork at a desk shared across shifts.',
        ),
    };
    const privacyNotes = [
        [
            t('Submitting a project brief'),
            t(
                'When you submit a project brief, the details you enter are saved as an enquiry for the team to review. Include only the information needed to describe your project.',
            ),
        ],
        [
            t('Contact preferences'),
            t(
                'Your chosen contact method tells the team how you prefer to be contacted. Avoid entering unnecessary confidential information.',
            ),
        ],
        [
            t('Downloading a brief'),
            t(
                'If you download a copy, it contains the details you entered. You control that file. Remove it from your downloads after use on a shared device.',
            ),
        ],
        [
            t('Browser settings'),
            t(
                'The site can remember your display preference in this browser. To reset it, clear the site data in your browser settings.',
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
    const displayDate = (id: string) => publicFormats(lang).date(updated(id));
    const articles = [...insights].sort((a, b) =>
        updated(b.id).localeCompare(updated(a.id)),
    );
    const letterhead = insight?.id === 'brand-guide';
    const tools = {
        identity: {
            slug: 'discover',
            icon: 'compass',
            name: t('Identity discovery'),
            file: 'identity-profile',
        },
        technology: {
            slug: 'develop',
            icon: 'tree',
            name: t('Workflow planner'),
            file: 'workflow-plan',
        },
        environment: {
            slug: 'deploy',
            icon: 'rocket',
            name: t('Launch readiness check'),
            file: 'launch-check',
        },
    };
    const free = t('Free tool');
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
        ? t('All services')
        : project
          ? t('Back to projects')
          : t('All articles');
    const start = t('Start a project');
    const concept = t('Design concept');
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
                                {t('Find publications and free templates')}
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
                                        {t('See what’s included')}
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
                                {t('Explore our design concepts')}
                            </a>
                            <a className="text-link" href={href('products')}>
                                {t('Explore products in development')}
                            </a>
                        </div>
                        <div className="toolbox">
                            <h2>{t('Try a free tool')}</h2>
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
                {path === 'work' && <WorkspaceCaseTeaser lang={lang} />}
                {path === 'work' && (
                    <section
                        aria-label={t('Illustrative concepts')}
                        data-work-index
                    >
                        <h2>{t('Illustrative concepts')}</h2>
                        <div
                            className="filters"
                            role="group"
                            aria-label={t('Filter by project type')}
                            hidden
                        >
                            <button
                                type="button"
                                data-filter="all"
                                aria-pressed="true"
                            >
                                <Glyph name="grid" size={18} />{' '}
                                {t('All projects')}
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
                            data-label={t('Projects shown')}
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
                                            <LibrarySample />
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
                                        {t('View concept')}
                                    </span>
                                </a>
                            ))}
                        </div>
                        <p role="status" data-work-empty hidden>
                            {t('No projects match this filter.')}
                        </p>
                    </section>
                )}

                {path === 'insights' && (
                    <section
                        aria-label={t('Journal articles')}
                        data-insights
                        data-list="article"
                    >
                        <div className="search-tools" hidden>
                            <label htmlFor="find-guide">
                                {t('Search articles')}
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
                                    placeholder={t('Try “desk” or “letter”')}
                                />
                            </div>
                            <p
                                role="status"
                                className="count"
                                data-total
                                data-label={t('Articles found')}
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
                                        {t('Read article')}
                                    </span>
                                </div>
                            </a>
                        ))}
                        <div data-empty hidden>
                            <h2>{t('No articles found')}</h2>
                            <p>
                                {t('Try a shorter search or clear the filter.')}
                            </p>
                            <button
                                type="button"
                                className="btn outline"
                                data-clear
                            >
                                {t('Clear search')}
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
                                    <LibrarySample />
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
                                        ? t('Web design')
                                        : t('Book publishing')}
                                </div>
                                <h2>{name}</h2>
                                <p>
                                    {name === 'Studiora'
                                        ? t(
                                              'Design a website visually, arrange each section and check the layout on different screens before handing it over.',
                                          )
                                        : t(
                                              'Prepare a manuscript for publication and work on its cover and interior pages together.',
                                          )}
                                </p>
                                <span>{t('In development')}</span>
                                <a
                                    className="go"
                                    href={href(
                                        name === 'Studiora'
                                            ? 'work/library'
                                            : 'resources',
                                    )}
                                >
                                    {name === 'Studiora'
                                        ? t('Explore a website concept')
                                        : t('Browse free publications')}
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
                        <p className="eyebrow">{t('Our method')}</p>
                        <h2>{t('Where can we join your team?')}</h2>
                        <p className="method-note">
                            {t(
                                'Each service stands on its own. Bring us an idea, an approved plan or a system you already use.',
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
                                    {t('Explore options')}
                                </a>
                            </div>
                            <div>
                                <p>{stage.action}</p>
                                <dl>
                                    <dt>{t('Your role')}</dt>
                                    <dd>{stage.client}</dd>
                                    <dt>{t('What you receive')}</dt>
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
                            {t('Return to the form')}
                        </a>
                    </>
                )}

                {detail && relatedId && (
                    <>
                        <section data-unavailable hidden>
                            <h2 role="heading" aria-level={1}>
                                {t('This page is no longer available.')}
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
                                                    {t('Explore options')}{' '}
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
                                            <LibrarySample />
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
                                        <h2>{t('What’s included')}</h2>
                                        <p>
                                            {t(
                                                'Choose the service you need. Open an offer to see what we provide before and after delivery.',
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
                                                                )}
                                                            </span>
                                                            <span className="when-open">
                                                                {t(
                                                                    'Hide details',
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
                                                                              lang,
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
                                                ? t('Where we start')
                                                : t('The challenge')}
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
                                            <h2>{t('The approach')}</h2>
                                            <p className="copy" data-part="1">
                                                {project.approach}
                                            </p>
                                        </section>
                                    )}
                                    <section className="row" data-block="scope">
                                        <h2>
                                            {service
                                                ? t('What we deliver')
                                                : t('The proposal')}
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
                                                ? t('Getting started')
                                                : t('How to test it')}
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
                                                  )
                                                : tool.name}
                                        </h2>
                                        <p className="description">
                                            {letterhead
                                                ? t(
                                                      'Start with an editable letterhead or design one online. The guide includes a checklist for the first printout.',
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
                                                ? t('Design online')
                                                : t('Open the free tool')}
                                        </a>
                                        <a href={href('resources')}>
                                            <Glyph name="folder" size={19} />
                                            {t('All free resources')}
                                        </a>
                                    </div>
                                </aside>
                            )}
                            <nav
                                className="related"
                                aria-label={t('Related pages')}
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
