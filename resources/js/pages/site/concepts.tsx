import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import { editorial } from './lib/editorial';
import '../../../css/v11/site/studio.css';
import './concepts.css';
import { siteImage, slotImg } from '@/lib/media-slots';
function Studio({ lang }: Pick<SitePageProps, 'lang'>) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const home = '/' + lang + '/';
    const lines = [
        [
            t('Helping people', 'Aider chacun à'),
            t('work better.', 'mieux travailler.'),
        ],
        [t('One identity,', 'Une identité,'), t('everywhere.', 'partout.')],
        [
            t('Simpler tools,', 'Des outils simples,'),
            t('clearer decisions.', 'des choix clairs.'),
        ],
        [
            t('Shared spaces,', 'Un lieu partagé,'),
            t('personal comfort.', 'un confort à soi.'),
        ],
    ];
    const slides = [
        {
            id: 'studio' as const,
            title: t(
                'Design & technology studio',
                'Studio de design et technologie',
            ),
            intro: t(
                'We design brand identities, software and workspaces around the people who use them.',
                'Nous concevons des identités de marque, des logiciels et des espaces adaptés à celles et ceux qui les utilisent.',
            ),
        },
        ...editorial[lang].services,
    ];
    const project = t('Start a project', 'Parler d’un projet');

    return (
        <>
            <section
                className="hero"
                aria-label={t('Inside Elcomware', 'Découvrir Elcomware')}
                aria-roledescription={t('carousel', 'carrousel')}
            >
                {slides.map(({ id }, index) => (
                    <Photo
                        name={id}
                        alt=""
                        priority={!index}
                        sizes="100vw"
                        className={
                            'backdrop ' +
                            id +
                            (index === 0 ? ' visible-slide' : '')
                        }
                    />
                ))}
                <div className="wrap stage">
                    <div className="copy" aria-live="polite" aria-atomic="true">
                        <p className="eyebrow" data-field="title">
                            {slides[0].title}
                        </p>
                        <h1>
                            <span data-field="line">{lines[0][0]}</span>{' '}
                            <em data-field="accent">{lines[0][1]}</em>
                        </h1>
                        <p className="hero-intro" data-field="intro">
                            {slides[0].intro}
                        </p>
                        <div className="pair">
                            <a
                                className="btn"
                                data-brief
                                href={home + 'contact/'}
                            >
                                {project}
                                <Glyph name="diagonal" size={19} />
                            </a>
                            <a className="more" data-more href="#services">
                                <span data-field="link">
                                    {t('Explore services', 'Nos services')}
                                </span>
                                <Glyph name="next" size={19} />
                            </a>
                        </div>
                    </div>
                    <div className="deck">
                        <div className="controls">
                            <button
                                type="button"
                                data-step="-1"
                                aria-label={t(
                                    'Previous slide',
                                    'Vue précédente',
                                )}
                            >
                                <Glyph name="back" />
                            </button>
                            <button
                                type="button"
                                data-step="1"
                                aria-label={t('Next slide', 'Vue suivante')}
                            >
                                <Glyph name="next" />
                            </button>
                            <span className="num" data-index>
                                01
                            </span>
                            <div className="scale">
                                {slides.map(({ id, title }, index) => (
                                    <button
                                        type="button"
                                        data-slide={index}
                                        aria-label={title}
                                        aria-current={
                                            index === 0 ? 'true' : 'false'
                                        }
                                        data-line={lines[index][0]}
                                        data-accent={lines[index][1]}
                                        data-intro={slides[index].intro}
                                        data-title={title}
                                        data-link={
                                            index === 0
                                                ? t(
                                                      'Explore services',
                                                      'Nos services',
                                                  )
                                                : t(
                                                      'View service',
                                                      'Voir le service',
                                                  )
                                        }
                                        data-href={
                                            index === 0
                                                ? '#services'
                                                : home + 'services/' + id + '/'
                                        }
                                        data-contact={
                                            home +
                                            'contact/' +
                                            (index ? '?service=' + id : '')
                                        }
                                    ></button>
                                ))}
                            </div>
                            <span className="num total">04</span>
                        </div>
                        <a className="scroll" href="#services">
                            {t('Scroll to explore', 'Découvrir')}
                            <Glyph name="down" size={18} />
                        </a>
                    </div>
                </div>
            </section>
        </>
    );
}
function Photo({
    name,
    alt,
    className: css,
    sizes = '(max-width:760px) 100vw,55vw',
    priority = false,
}: {
    name: string;
    alt: string;
    className?: string;
    sizes?: string;
    priority?: boolean;
}) {
    const file = (width: number) => siteImage(name, width);

    return (
        <img
            className={css}
            width="1536"
            height="1024"
            src={file(1024)}
            srcSet={slotImg('site.image.' + name).srcSet}
            sizes={sizes}
            loading={priority ? 'eager' : 'lazy'}
            fetchPriority={priority ? 'high' : 'auto'}
            decoding="async"
            alt={alt}
        />
    );
}
export default function HomePage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    useEffect(() => {
        void import('./lib/concepts');
    }, []);
    const home = '/' + lang + '/';
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const { work, services } = editorial[lang];
    const options = [
        {
            id: 'studio',
            photo: 'studio',
            title: 'Studio',
            summary: t(
                'Lead with people and the promise of better working conditions.',
                'Présenter les personnes et la promesse de mieux travailler.',
            ),
        },
        {
            id: 'work',
            photo: 'identity',
            title: t('Work', 'Projets'),
            summary: t(
                'Open with a project and let buyers explore our approach through examples.',
                'Montrer notre démarche en ouvrant sur un exemple de projet.',
            ),
        },
        {
            id: 'institution',
            photo: 'environment',
            title: 'Institution',
            summary: t(
                'Begin with a choice between launching and improving an institution.',
                'Commencer par un choix entre créer une institution et améliorer l’existant.',
            ),
        },
    ] as const;
    const goals = [
        {
            id: 'launch',
            title: t('We’re starting out', 'Nous démarrons'),
            copy: t(
                'Set an opening date. We’ll map the essentials for day one, from the first letter to the reception desk.',
                'Fixez une date d’ouverture. Nous définirons les besoins du premier jour, du courrier au poste d’accueil.',
            ),
            action: t('Plan a launch', 'Préparer le lancement'),
        },
        {
            id: 'upgrade',
            title: t('We’re upgrading', 'Nous évoluons'),
            copy: t(
                'Choose one task that slows your team down. We’ll review what to keep and test a change before rolling it out.',
                'Repérez une tâche qui ralentit votre équipe. Nous verrons ce qui mérite d’être conservé et testerons les changements avant le déploiement.',
            ),
            action: t('Plan an upgrade', 'Préparer les changements'),
        },
    ];
    const portfolio = path === 'concepts/work';
    const needs = path === 'concepts/institution';

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <div className="concepts">
                {path === 'concepts' ? (
                    <section className="wrap chapter">
                        <p className="eyebrow">
                            {t('Design review', 'Revue de conception')}
                        </p>
                        <h1>
                            {t(
                                'Three ways into Elcomware.',
                                'Trois façons de découvrir Elcomware.',
                            )}
                        </h1>
                        <div className="trio">
                            {options.map(({ id, photo, title, summary }) => (
                                <a
                                    key={id}
                                    className="choice"
                                    href={home + 'concepts/' + id + '/'}
                                >
                                    <Photo
                                        name={photo}
                                        priority
                                        alt=""
                                        sizes="(max-width:760px) 100vw, 31vw"
                                    />
                                    <h2>
                                        {title}
                                        <Glyph name="diagonal" size={24} />
                                    </h2>
                                    <p>{summary}</p>
                                </a>
                            ))}
                        </div>
                    </section>
                ) : (
                    <>
                        {portfolio ? (
                            <section className="wrap showcase">
                                <p className="eyebrow">
                                    {t(
                                        'Selected design concepts',
                                        'Sélection de concepts',
                                    )}
                                </p>
                                <div className="show-head">
                                    <h1>
                                        {t(
                                            'Our work in practice.',
                                            'Nos projets en pratique.',
                                        )}
                                    </h1>
                                    <a
                                        className="text-link"
                                        href={home + 'contact/'}
                                    >
                                        {t(
                                            'Start a project',
                                            'Parler d’un projet',
                                        )}
                                        <Glyph name="diagonal" />
                                    </a>
                                </div>
                                <div className="gallery">
                                    {work.map((item, i) => (
                                        <a
                                            href={
                                                home + 'work/' + item.id + '/'
                                            }
                                            className="project"
                                        >
                                            <Photo
                                                name={item.service}
                                                priority={i === 0}
                                                alt=""
                                            />
                                            <div className="caption">
                                                <span>
                                                    {item.sector} &nbsp;/&nbsp;{' '}
                                                    {t('Concept', 'Concept')} 0
                                                    {i + 1}
                                                </span>
                                                <h2>
                                                    {item.title}
                                                    <Glyph name="diagonal" />
                                                </h2>
                                            </div>
                                        </a>
                                    ))}
                                </div>
                            </section>
                        ) : needs ? (
                            <section className="institution">
                                <div className="wrap need-grid">
                                    <div className="decision">
                                        <p className="eyebrow">
                                            {t(
                                                'For institutions',
                                                'Pour les institutions',
                                            )}
                                        </p>
                                        <h1>
                                            {t(
                                                'Where is your team starting from?',
                                                'Où en est votre équipe ?',
                                            )}
                                        </h1>
                                        <div className="switches">
                                            {goals.map((goal, i) => (
                                                <button
                                                    type="button"
                                                    data-goal={goal.id}
                                                    aria-pressed={
                                                        String(i === 0) as
                                                            | 'true'
                                                            | 'false'
                                                    }
                                                    data-copy={goal.copy}
                                                    data-action={goal.action}
                                                >
                                                    {goal.title}
                                                </button>
                                            ))}
                                        </div>
                                        <p
                                            className="answer"
                                            aria-live="polite"
                                        >
                                            {goals[0].copy}
                                        </p>
                                        <a
                                            className="btn"
                                            id="needs-link"
                                            href={home + 'contact/?goal=launch'}
                                        >
                                            <span>{goals[0].action}</span>
                                            <Glyph name="next" />
                                        </a>
                                        <noscript>
                                            <a
                                                className="text-link"
                                                href={
                                                    home +
                                                    'contact/?goal=upgrade'
                                                }
                                            >
                                                {goals[1].action}
                                            </a>
                                        </noscript>
                                    </div>
                                    <Photo
                                        name="environment"
                                        alt=""
                                        className="need-photo"
                                        priority
                                    />
                                </div>
                            </section>
                        ) : (
                            <Studio lang={lang} />
                        )}
                        <section className="wrap chapter" id="services">
                            <p className="eyebrow">
                                {t('Our services', 'Nos services')}
                            </p>
                            <div className="show-head">
                                <h2>
                                    {t('What we build', 'Nos savoir-faire')}
                                </h2>
                                <a
                                    className="text-link"
                                    href={home + 'services/'}
                                >
                                    {t('All services', 'Tous les services')}
                                    <Glyph name="next" />
                                </a>
                            </div>
                            <div className="trio">
                                {services.map((service) => (
                                    <a
                                        className="discipline"
                                        href={
                                            home +
                                            'services/' +
                                            service.id +
                                            '/'
                                        }
                                    >
                                        <Glyph name={service.id} size={32} />
                                        <h3>{service.title}</h3>
                                        <p>{service.intro}</p>
                                        <span>
                                            {t(
                                                'View service',
                                                'Voir le service',
                                            )}{' '}
                                            <Glyph name="next" size={18} />
                                        </span>
                                    </a>
                                ))}
                            </div>
                        </section>
                        <section className="feature">
                            <div className="wrap split">
                                <Photo
                                    name={portfolio ? 'studio' : 'identity'}
                                    alt=""
                                />
                                <div>
                                    <p className="eyebrow">
                                        {portfolio
                                            ? t('Our process', 'Notre méthode')
                                            : t(
                                                  'Concept project · Education',
                                                  'Projet conceptuel · Éducation',
                                              )}
                                    </p>
                                    <h2>
                                        {portfolio
                                            ? t(
                                                  'Bring us the part you need help with.',
                                                  'Confiez-nous la partie qui vous manque.',
                                              )
                                            : work[0].title}
                                    </h2>
                                    <p>
                                        {portfolio
                                            ? t(
                                                  'You can bring us a first idea, a finished design or equipment that needs installing. We’ll agree on what to keep and where to step in.',
                                                  'Vous pouvez venir avec une idée, une maquette finalisée ou du matériel à installer. Nous définirons ensemble ce qu’il faut conserver et le travail à nous confier.',
                                              )
                                            : work[0].intro}
                                    </p>
                                    <a
                                        href={
                                            home +
                                            (portfolio
                                                ? 'about/'
                                                : 'work/school/')
                                        }
                                        className="text-link"
                                    >
                                        {portfolio
                                            ? t('How we work', 'Notre démarche')
                                            : t(
                                                  'Explore this concept',
                                                  'Voir le concept',
                                              )}
                                        <Glyph name="next" />
                                    </a>
                                </div>
                            </div>
                        </section>
                    </>
                )}
            </div>
        </SiteLayout>
    );
}
HomePage.layout = ownLayout;
