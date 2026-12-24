import { useT } from '@/lib/i18n';
import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { usePageMeta } from './content/titles';
import '@styles/site/discover.css';
import { brandLogo, downloadRoute } from '@/lib/media-slots';
export default function DiscoverPage({ lang, path, contact }: SitePageProps) {
    const meta = usePageMeta(lang, path);
    useEffect(() => {
        void import('./lib/discovery');
    }, []);
    const { t } = useT();
    const title = t('Identity discovery');
    const worksheet = downloadRoute('identity-profile', lang);
    const examples = {
        public: t('We help families find and apply for local childcare.'),
        partners: t(
            'We help rural schools equip classrooms with locally made furniture.',
        ),
        team: t('We help new volunteers lead their first reading group.'),
    };
    const startingActions = {
        no: t('Agree on a shared purpose before choosing a design.'),
        launch: t('Try one real example with your audience before you launch.'),
        upgrade: t(
            'Identify what people already recognise before you redesign it.',
        ),
        unsure: t('Find the first misunderstanding and fix it in one place.'),
    };
    const questions = [
        {
            name: 'goal',
            label: t('Starting point'),
            title: t('Where are you starting from?'),
            choices: [
                {
                    id: 'launch',
                    icon: 'rocket',
                    text: t('We’re launching a new organisation'),
                    advice: t(
                        'Pick the first document a visitor will see and use it to test your new identity.',
                    ),
                },
                {
                    id: 'upgrade',
                    icon: 'layers',
                    text: t('We’re updating an existing identity'),
                    advice: t(
                        'Collect three examples of your current identity. Mark what people already recognise and want to keep.',
                    ),
                },
                {
                    id: 'unsure',
                    icon: 'compass',
                    text: t('We’re deciding what to change'),
                    advice: t(
                        'Ask two people where they last had trouble understanding what you do. Start with the point they have in common.',
                    ),
                },
            ],
        },
        {
            name: 'audience',
            label: t('Audience'),
            title: t('Who needs to understand your work first?'),
            choices: [
                {
                    id: 'public',
                    icon: 'people',
                    text: t('The people we serve'),
                    advice: t(
                        'Show a first-time visitor one page. Ask what help they can get and how to request it.',
                    ),
                },
                {
                    id: 'partners',
                    icon: 'hand',
                    text: t('Partners and funders'),
                    advice: t(
                        'Open with a specific example of your work. Ask a partner what changed and where they could contribute.',
                    ),
                },
                {
                    id: 'team',
                    icon: 'briefcase',
                    text: t('Our staff and volunteers'),
                    advice: t(
                        'Give a new colleague a common request. Check whether they can explain your response and find the right template.',
                    ),
                },
            ],
        },
        {
            name: 'purpose',
            label: t('Mission'),
            title: t(
                'Can your team agree on one sentence that explains why you exist?',
            ),
            choices: [
                {
                    id: 'yes',
                    icon: 'check',
                    text: t('Yes, we have a shared statement'),
                    advice: t(
                        'Read your statement aloud. Keep it if a visitor can repeat the idea in their own words.',
                    ),
                },
                {
                    id: 'no',
                    icon: 'messages',
                    text: t('No, our explanations differ'),
                    offer: 'offer-purpose',
                    advice: t(
                        'Ask each team member to finish “We help … to …”. Agree on the people you serve and the change you promise.',
                    ),
                },
            ],
        },
        {
            name: 'priorities',
            label: t('Priorities'),
            title: t('What would you like to work on?'),
            multiple: true,
            choices: [
                {
                    id: 'voice',
                    icon: 'messages',
                    text: t('Our name and the words we use'),
                    offer: 'offer-voice',
                    advice: t(
                        'Write a two-line introduction and a plain-language description of your most requested service.',
                    ),
                },
                {
                    id: 'identity',
                    icon: 'palette',
                    text: t('Logo, colours and type'),
                    offer: 'offer-identity',
                    advice: t(
                        'Test one logo and colour palette at phone size and on a black-and-white printout.',
                    ),
                },
                {
                    id: 'letters',
                    icon: 'file',
                    text: t('Letterheads and templates'),
                    offer: 'offer-identity',
                    advice: t(
                        'Try a two-page letter. Check that the recipient can find your name, the date and a way to reply on the first page.',
                    ),
                },
                {
                    id: 'web',
                    icon: 'monitor',
                    text: t('Our public website'),
                    offer: 'offer-technology',
                    advice: t(
                        'Ask a visitor to find a service and start an enquiry from their phone. Record where they hesitate.',
                    ),
                },
                {
                    id: 'space',
                    icon: 'armchair',
                    text: t('Our reception space'),
                    offer: 'offer-spaces',
                    advice: t(
                        'Walk in from the entrance. Check what a seated visitor can see, read and reach at the desk.',
                    ),
                },
                {
                    id: 'training',
                    icon: 'graduation',
                    text: t('Teaching staff to use the brand'),
                    offer: 'offer-training',
                    advice: t(
                        'Have two colleagues prepare the same letter independently. Turn their differences into a short checklist.',
                    ),
                },
            ],
        },
    ];

    return (
        <SiteLayout lang={lang} path={path} contact={contact} {...meta}>
            <section
                className="wrap discovery"
                aria-labelledby="discover-title"
            >
                <ShortHero
                    titleId="discover-title"
                    icon="compass"
                    eyebrow={title}
                    title={t('What makes you recognisable?')}
                    description={t(
                        'Answer four questions to identify what your brand needs. Take away a plan your team can use right away.',
                    )}
                />
                <noscript>
                    <p>
                        <a className="text-link" href={worksheet} download>
                            {t('Download an identity worksheet instead')}
                        </a>
                    </p>
                </noscript>
                <div className="discover-grid" data-discover data-lang={lang}>
                    <aside>
                        <div className="chapter">
                            <span>{t('Your answers')}</span>
                            <bdi>
                                <span data-position>1</span> / <span>4</span>
                            </bdi>
                            <progress
                                aria-label={title}
                                max="4"
                                value="1"
                            ></progress>
                        </div>
                        <ol aria-label={title}>
                            {questions.map((question, index) => (
                                <li
                                    aria-current={
                                        index === 0 ? 'step' : undefined
                                    }
                                >
                                    <button
                                        type="button"
                                        data-step-link
                                        disabled
                                    >
                                        <span>{'0' + (index + 1)}</span>
                                        <strong>{question.label}</strong>
                                        <Glyph name="check" size={17} />
                                    </button>
                                </li>
                            ))}
                        </ol>
                        <p className="privacy">
                            <Glyph name="shield" size={18} />
                            {t(
                                'Your answers stay in this tab until you submit a brief.',
                            )}
                        </p>
                    </aside>

                    <form id="discovery-form" autoComplete="off" noValidate>
                        {questions.map((question, index) => (
                            <fieldset
                                hidden={index !== 0}
                                aria-describedby={'tip-' + question.name}
                            >
                                <legend tabIndex={-1}>{question.title}</legend>
                                <p id={'tip-' + question.name}>
                                    {question.multiple
                                        ? t('Select all that apply.')
                                        : t('Choose one answer.')}
                                </p>
                                <div
                                    className={cx([
                                        'choices',
                                        { multiple: question.multiple },
                                    ])}
                                >
                                    {question.choices.map((choice) => (
                                        <label>
                                            <input
                                                type={
                                                    question.multiple
                                                        ? 'checkbox'
                                                        : 'radio'
                                                }
                                                name={question.name}
                                                defaultValue={choice.id}
                                                data-offer={
                                                    'offer' in choice
                                                        ? choice.offer
                                                        : undefined
                                                }
                                            />
                                            <Glyph
                                                name={choice.icon}
                                                size={22}
                                            />
                                            <span>{choice.text}</span>
                                        </label>
                                    ))}
                                </div>
                                {index === 0 && (
                                    <label className="optional">
                                        {t('Organisation name (optional)')}
                                        <input
                                            type="text"
                                            name="organisation"
                                            maxLength={80}
                                            dir="auto"
                                        />
                                    </label>
                                )}
                                {question.name === 'purpose' && (
                                    <label className="optional">
                                        {t(
                                            'Draft your purpose in one sentence (optional)',
                                        )}
                                        <textarea
                                            name="statement"
                                            maxLength={210}
                                            rows={2}
                                            dir="auto"
                                            placeholder={t('We help … to …')}
                                            aria-describedby="purpose-example"
                                        ></textarea>
                                        <small id="purpose-example">
                                            <strong>{t('Example')}</strong>
                                            {Object.entries(examples).map(
                                                ([key, line]) => (
                                                    <span
                                                        data-example={key}
                                                        hidden
                                                    >
                                                        {line}
                                                    </span>
                                                ),
                                            )}
                                        </small>
                                    </label>
                                )}
                                {question.choices.map((choice) => (
                                    <span hidden id={'advice-' + choice.id}>
                                        {choice.advice}
                                    </span>
                                ))}
                            </fieldset>
                        ))}
                        <p id="discovery-error" role="alert" hidden>
                            {t('Select an answer to continue.')}
                        </p>
                        <div className="actions">
                            <button
                                type="button"
                                className="text-link"
                                data-back
                                hidden
                            >
                                {t('Back')}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-review
                                hidden
                            >
                                {t('Update plan')}
                            </button>
                            <button type="submit" className="btn" disabled>
                                <span data-next>{t('Continue')}</span>
                                <span data-finish hidden>
                                    {t('See my plan')}
                                </span>
                                <Glyph name="arrow" size={18} />
                            </button>
                        </div>
                    </form>

                    <article
                        id="discovery-plan"
                        aria-labelledby="plan-title"
                        hidden
                    >
                        <div className="print-head">
                            <img
                                src={brandLogo()}
                                alt="Elcomware"
                                width="150"
                                height="39"
                            />
                            <time data-report-date></time>
                        </div>
                        <h2 id="plan-title" tabIndex={-1}>
                            {t('Your identity plan')}
                        </h2>
                        <p
                            className="plan-summary"
                            dir="auto"
                            translate="no"
                            hidden
                        ></p>
                        <div className="draft" hidden>
                            <strong>{t('Working statement')}</strong>
                            <p dir="auto" translate="no"></p>
                        </div>
                        <div className="start-here">
                            <Glyph name="target" size={29} />
                            <div>
                                <strong>{t('Start here')}</strong>
                                {Object.entries(startingActions).map(
                                    ([key, line]) => (
                                        <p data-start={key} hidden>
                                            {line}
                                        </p>
                                    ),
                                )}
                            </div>
                        </div>
                        <div className="plan-tools">
                            <button
                                type="button"
                                className="text-link"
                                data-print
                            >
                                <Glyph name="print" size={18} />
                                {t('Print or save PDF')}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-plan-download
                            >
                                <Glyph name="file" size={18} />
                                {t('Download plan (.txt)')}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-revise
                            >
                                <Glyph name="pen" size={18} />
                                {t('Edit answers')}
                            </button>
                        </div>
                        <h3>{t('First steps')}</h3>
                        <ol data-advice-list></ol>
                        <a
                            className="text-link"
                            data-letterhead
                            href={'/' + lang + '/letterhead/'}
                            hidden
                        >
                            <Glyph name="file" size={18} />
                            {t('Try the free letterhead designer')}
                        </a>
                        <details className="proposal">
                            <summary>
                                <span>{t('See services and an estimate')}</span>
                                <Glyph name="down" size={18} />
                            </summary>
                            <p data-pending hidden role="status">
                                {t('Loading services…')}
                            </p>
                            <div data-quote-body hidden>
                                <h3>{t('Suggested services')}</h3>
                                <p data-estimate-note>
                                    {t(
                                        'Selected services appear in your brief and saved plan. Close this panel for the plan alone. Prices are examples.',
                                    )}
                                </p>
                                <span data-offer-link hidden>
                                    {t('What’s included (new tab)')}
                                </span>
                                <div id="discovery-offers"></div>
                                <p data-unavailable hidden>
                                    {t(
                                        'Some services have no current estimate. You can still include your priorities in the brief.',
                                    )}
                                </p>
                                <div
                                    className="total"
                                    aria-live="polite"
                                    hidden
                                >
                                    <strong>
                                        {t('Illustrative estimate')}
                                    </strong>
                                    <strong data-total></strong>
                                </div>
                            </div>
                        </details>
                        <p data-storage-message hidden role="alert">
                            {t(
                                'Your browser blocked the transfer. Download your plan and copy it into the brief, or continue with just the selected services.',
                            )}
                        </p>
                        <div className="actions">
                            <button
                                type="button"
                                className="btn"
                                data-brief-start
                            >
                                <span data-plan-alone>
                                    {t('Use this plan in my brief')}
                                </span>
                                <span data-together hidden>
                                    {t('Add plan and services to my brief')}
                                </span>
                                <Glyph name="arrow" size={18} />
                            </button>
                        </div>
                        <p className="brief-hint">
                            {t('Review your brief before submitting it.')}
                        </p>
                        <section className="next-tools">
                            <h3>{t('Keep working for free')}</h3>
                            <a href={worksheet} download>
                                <Glyph name="file" size={22} />
                                {t('Download the identity worksheet (.docx)')}
                            </a>
                            <a href={'/' + lang + '/develop/'}>
                                <Glyph name="plans" size={22} />
                                {t('Map a workflow')}
                            </a>
                            <a href={'/' + lang + '/deploy/'}>
                                <Glyph name="rocket" size={22} />
                                {t('Check launch readiness')}
                            </a>
                        </section>
                        <button
                            type="button"
                            className="text-link"
                            data-restart
                        >
                            {t('Start over')}
                        </button>
                    </article>
                </div>
            </section>
        </SiteLayout>
    );
}
DiscoverPage.layout = ownLayout;
