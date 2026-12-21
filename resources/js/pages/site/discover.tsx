import { cx } from './lib/cx';
import { ShortHero } from './components/ShortHero';
import { Glyph } from './components/Glyph';
import { useEffect } from 'react';
import {
    SiteLayout,
    ownLayout,
    type SitePageProps,
} from './components/SiteLayout';
import { pageMeta } from './content/titles';
import '../../../css/v11/site/discover.css';
import { brandLogo, downloadRoute } from '@/lib/media-slots';
export default function DiscoverPage({ lang, path, contact }: SitePageProps) {
    const meta = pageMeta(lang, path);
    useEffect(() => {
        void import('./lib/discovery');
    }, []);
    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    const title = t('Identity discovery', 'Diagnostic d’identité');
    const worksheet = downloadRoute('identity-profile', lang);
    const examples = {
        public: t(
            'We help families find and apply for local childcare.',
            'Nous aidons les familles à trouver une place en crèche et à déposer leur dossier.',
        ),
        partners: t(
            'We help rural schools equip classrooms with locally made furniture.',
            'Nous aidons les écoles rurales à équiper leurs classes de mobilier fabriqué sur place.',
        ),
        team: t(
            'We help new volunteers lead their first reading group.',
            'Nous aidons les nouveaux bénévoles à animer leur premier groupe de lecture.',
        ),
    };
    const startingActions = {
        no: t(
            'Agree on a shared purpose before choosing a design.',
            'Accordez-vous sur votre mission avant de choisir un style.',
        ),
        launch: t(
            'Try one real example with your audience before you launch.',
            'Testez un exemple concret avec votre public avant le lancement.',
        ),
        upgrade: t(
            'Identify what people already recognise before you redesign it.',
            'Repérez ce que le public reconnaît déjà avant de le modifier.',
        ),
        unsure: t(
            'Find the first misunderstanding and fix it in one place.',
            'Repérez le premier malentendu et corrigez-le sur un seul support.',
        ),
    };
    const questions = [
        {
            name: 'goal',
            label: t('Starting point', 'Point de départ'),
            title: t(
                'Where are you starting from?',
                'Quel est votre point de départ ?',
            ),
            choices: [
                {
                    id: 'launch',
                    icon: 'rocket',
                    text: t(
                        'We’re launching a new organisation',
                        'Nous lançons une organisation',
                    ),
                    advice: t(
                        'Pick the first document a visitor will see and use it to test your new identity.',
                        'Choisissez le premier document que verra votre public pour tester votre nouvelle identité.',
                    ),
                },
                {
                    id: 'upgrade',
                    icon: 'layers',
                    text: t(
                        'We’re updating an existing identity',
                        'Nous actualisons une identité existante',
                    ),
                    advice: t(
                        'Collect three examples of your current identity. Mark what people already recognise and want to keep.',
                        'Rassemblez trois exemples de votre identité actuelle. Relevez ce que votre public reconnaît et souhaite conserver.',
                    ),
                },
                {
                    id: 'unsure',
                    icon: 'compass',
                    text: t(
                        'We’re deciding what to change',
                        'Nous cherchons ce qu’il faut changer',
                    ),
                    advice: t(
                        'Ask two people where they last had trouble understanding what you do. Start with the point they have in common.',
                        'Demandez à deux personnes ce qui les a récemment empêchées de comprendre votre action. Commencez par ce qu’elles ont en commun.',
                    ),
                },
            ],
        },
        {
            name: 'audience',
            label: t('Audience', 'Public'),
            title: t(
                'Who needs to understand your work first?',
                'Qui doit comprendre votre action en premier ?',
            ),
            choices: [
                {
                    id: 'public',
                    icon: 'people',
                    text: t(
                        'The people we serve',
                        'Les personnes que nous accompagnons',
                    ),
                    advice: t(
                        'Show a first-time visitor one page. Ask what help they can get and how to request it.',
                        'Montrez une page à une personne qui vous découvre. Demandez-lui quelle aide elle peut obtenir et comment la demander.',
                    ),
                },
                {
                    id: 'partners',
                    icon: 'hand',
                    text: t(
                        'Partners and funders',
                        'Les partenaires et les financeurs',
                    ),
                    advice: t(
                        'Open with a specific example of your work. Ask a partner what changed and where they could contribute.',
                        'Présentez un exemple précis de votre travail. Demandez à un partenaire ce qui a changé et comment il pourrait y contribuer.',
                    ),
                },
                {
                    id: 'team',
                    icon: 'briefcase',
                    text: t(
                        'Our staff and volunteers',
                        'Nos équipes et nos bénévoles',
                    ),
                    advice: t(
                        'Give a new colleague a common request. Check whether they can explain your response and find the right template.',
                        'Confiez une demande courante à un nouveau collègue. Vérifiez s’il peut expliquer la réponse et retrouver le bon modèle.',
                    ),
                },
            ],
        },
        {
            name: 'purpose',
            label: t('Purpose', 'Mission'),
            title: t(
                'Can your team agree on one sentence that explains why you exist?',
                'Votre équipe s’accorde-t-elle sur une phrase qui explique votre raison d’être ?',
            ),
            choices: [
                {
                    id: 'yes',
                    icon: 'check',
                    text: t(
                        'Yes, we have a shared statement',
                        'Oui, nous avons une formulation commune',
                    ),
                    advice: t(
                        'Read your statement aloud. Keep it if a visitor can repeat the idea in their own words.',
                        'Lisez votre mission à voix haute. Gardez cette formulation si un visiteur peut la redire avec ses propres mots.',
                    ),
                },
                {
                    id: 'no',
                    icon: 'messages',
                    text: t(
                        'No, our explanations differ',
                        'Non, nos explications diffèrent',
                    ),
                    offer: 'offer-purpose',
                    advice: t(
                        'Ask each team member to finish “We help … to …”. Agree on the people you serve and the change you promise.',
                        'Invitez chacun à compléter « Nous aidons … à … ». Accordez-vous sur le public concerné et le changement promis.',
                    ),
                },
            ],
        },
        {
            name: 'priorities',
            label: t('Priorities', 'Priorités'),
            title: t(
                'What would you like to work on?',
                'Que souhaitez-vous améliorer ?',
            ),
            multiple: true,
            choices: [
                {
                    id: 'voice',
                    icon: 'messages',
                    text: t(
                        'Our name and the words we use',
                        'Notre nom et nos messages',
                    ),
                    offer: 'offer-voice',
                    advice: t(
                        'Write a two-line introduction and a plain-language description of your most requested service.',
                        'Rédigez une présentation en deux lignes et décrivez simplement votre service le plus demandé.',
                    ),
                },
                {
                    id: 'identity',
                    icon: 'palette',
                    text: t(
                        'Logo, colours and type',
                        'Logo, couleurs et typographie',
                    ),
                    offer: 'offer-identity',
                    advice: t(
                        'Test one logo and colour palette at phone size and on a black-and-white printout.',
                        'Testez un logo et une palette sur téléphone et sur une impression en noir et blanc.',
                    ),
                },
                {
                    id: 'letters',
                    icon: 'file',
                    text: t(
                        'Letterheads and templates',
                        'En-têtes et modèles de documents',
                    ),
                    offer: 'offer-identity',
                    advice: t(
                        'Try a two-page letter. Check that the recipient can find your name, the date and a way to reply on the first page.',
                        'Essayez un courrier de deux pages. Vérifiez que le destinataire trouve votre nom, la date et vos coordonnées dès la première page.',
                    ),
                },
                {
                    id: 'web',
                    icon: 'monitor',
                    text: t('Our public website', 'Notre site web'),
                    offer: 'offer-technology',
                    advice: t(
                        'Ask a visitor to find a service and start an enquiry from their phone. Record where they hesitate.',
                        'Demandez à un visiteur de trouver un service et de commencer une demande sur son téléphone. Notez ses hésitations.',
                    ),
                },
                {
                    id: 'space',
                    icon: 'armchair',
                    text: t('Our reception space', 'Notre espace d’accueil'),
                    offer: 'offer-spaces',
                    advice: t(
                        'Walk in from the entrance. Check what a seated visitor can see, read and reach at the desk.',
                        'Partez de l’entrée. Vérifiez ce qu’une personne assise peut voir, lire et atteindre au comptoir.',
                    ),
                },
                {
                    id: 'training',
                    icon: 'graduation',
                    text: t(
                        'Teaching staff to use the brand',
                        'Former les équipes à la charte',
                    ),
                    offer: 'offer-training',
                    advice: t(
                        'Have two colleagues prepare the same letter independently. Turn their differences into a short checklist.',
                        'Demandez à deux collègues de préparer la même lettre séparément. Transformez les différences en liste de contrôle.',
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
                    title={t(
                        'What makes you recognisable?',
                        'À quoi vous reconnaît-on ?',
                    )}
                    description={t(
                        'Answer four questions to identify what your brand needs. Take away a plan your team can use right away.',
                        'Quatre questions pour préciser les besoins de votre marque. Repartez avec un plan que votre équipe peut utiliser dès aujourd’hui.',
                    )}
                />
                <noscript>
                    <p>
                        <a className="text-link" href={worksheet} download>
                            {t(
                                'Download an identity worksheet instead',
                                'Télécharger une fiche d’identité à remplir',
                            )}
                        </a>
                    </p>
                </noscript>
                <div className="discover-grid" data-discover data-lang={lang}>
                    <aside>
                        <div className="chapter">
                            <span>{t('Your answers', 'Vos réponses')}</span>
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
                                'Vos réponses restent dans cet onglet jusqu’à l’envoi de votre demande.',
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
                                        ? t(
                                              'Select all that apply.',
                                              'Plusieurs réponses possibles.',
                                          )
                                        : t(
                                              'Choose one answer.',
                                              'Choisissez une réponse.',
                                          )}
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
                                        {t(
                                            'Organisation name (optional)',
                                            'Nom de l’organisation (facultatif)',
                                        )}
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
                                            'Formulez votre mission en une phrase (facultatif)',
                                        )}
                                        <textarea
                                            name="statement"
                                            maxLength={210}
                                            rows={2}
                                            dir="auto"
                                            placeholder={t(
                                                'We help … to …',
                                                'Nous aidons … à …',
                                            )}
                                            aria-describedby="purpose-example"
                                        ></textarea>
                                        <small id="purpose-example">
                                            <strong>
                                                {t('Example', 'Exemple')}
                                            </strong>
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
                            {t(
                                'Select an answer to continue.',
                                'Choisissez une réponse pour continuer.',
                            )}
                        </p>
                        <div className="actions">
                            <button
                                type="button"
                                className="text-link"
                                data-back
                                hidden
                            >
                                {t('Back', 'Retour')}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-review
                                hidden
                            >
                                {t('Update plan', 'Actualiser le plan')}
                            </button>
                            <button type="submit" className="btn" disabled>
                                <span data-next>
                                    {t('Continue', 'Continuer')}
                                </span>
                                <span data-finish hidden>
                                    {t('See my plan', 'Voir mon plan')}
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
                            {t('Your identity plan', 'Votre plan d’identité')}
                        </h2>
                        <p
                            className="plan-summary"
                            dir="auto"
                            translate="no"
                            hidden
                        ></p>
                        <div className="draft" hidden>
                            <strong>
                                {t(
                                    'Working statement',
                                    'Proposition de mission',
                                )}
                            </strong>
                            <p dir="auto" translate="no"></p>
                        </div>
                        <div className="start-here">
                            <Glyph name="target" size={29} />
                            <div>
                                <strong>
                                    {t('Start here', 'Par où commencer')}
                                </strong>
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
                                {t(
                                    'Print or save PDF',
                                    'Imprimer ou enregistrer en PDF',
                                )}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-plan-download
                            >
                                <Glyph name="file" size={18} />
                                {t(
                                    'Download plan (.txt)',
                                    'Télécharger le plan (.txt)',
                                )}
                            </button>
                            <button
                                type="button"
                                className="text-link"
                                data-revise
                            >
                                <Glyph name="pen" size={18} />
                                {t('Edit answers', 'Modifier mes réponses')}
                            </button>
                        </div>
                        <h3>{t('First steps', 'Premières étapes')}</h3>
                        <ol data-advice-list></ol>
                        <a
                            className="text-link"
                            data-letterhead
                            href={'/' + lang + '/letterhead/'}
                            hidden
                        >
                            <Glyph name="file" size={18} />
                            {t(
                                'Try the free letterhead designer',
                                'Créer un en-tête gratuitement',
                            )}
                        </a>
                        <details className="proposal">
                            <summary>
                                <span>
                                    {t(
                                        'See services and an estimate',
                                        'Voir les prestations et l’estimation',
                                    )}
                                </span>
                                <Glyph name="down" size={18} />
                            </summary>
                            <p data-pending hidden role="status">
                                {t(
                                    'Loading services…',
                                    'Chargement des prestations…',
                                )}
                            </p>
                            <div data-quote-body hidden>
                                <h3>
                                    {t(
                                        'Suggested services',
                                        'Services proposés',
                                    )}
                                </h3>
                                <p data-estimate-note>
                                    {t(
                                        'Selected services appear in your brief and saved plan. Close this panel for the plan alone. Prices are examples.',
                                        'Les prestations choisies figurent dans votre demande et votre plan enregistré. Fermez ce volet pour garder le plan seul. Tarifs indicatifs.',
                                    )}
                                </p>
                                <span data-offer-link hidden>
                                    {t(
                                        'What’s included (new tab)',
                                        'Voir le détail (nouvel onglet)',
                                    )}
                                </span>
                                <div id="discovery-offers"></div>
                                <p data-unavailable hidden>
                                    {t(
                                        'Some services have no current estimate. You can still include your priorities in the brief.',
                                        'Certains services n’ont pas d’estimation disponible. Vous pouvez indiquer vos priorités dans la demande.',
                                    )}
                                </p>
                                <div
                                    className="total"
                                    aria-live="polite"
                                    hidden
                                >
                                    <strong>
                                        {t(
                                            'Illustrative estimate',
                                            'Estimation indicative',
                                        )}
                                    </strong>
                                    <strong data-total></strong>
                                </div>
                            </div>
                        </details>
                        <p data-storage-message hidden role="alert">
                            {t(
                                'Your browser blocked the transfer. Download your plan and copy it into the brief, or continue with just the selected services.',
                                'Votre navigateur a bloqué le transfert. Téléchargez votre plan et copiez-le dans la demande, ou continuez avec les services choisis.',
                            )}
                        </p>
                        <div className="actions">
                            <button
                                type="button"
                                className="btn"
                                data-brief-start
                            >
                                <span data-plan-alone>
                                    {t(
                                        'Use this plan in my brief',
                                        'Préparer ma demande',
                                    )}
                                </span>
                                <span data-together hidden>
                                    {t(
                                        'Add plan and services to my brief',
                                        'Joindre le plan et les prestations choisies',
                                    )}
                                </span>
                                <Glyph name="arrow" size={18} />
                            </button>
                        </div>
                        <p className="brief-hint">
                            {t(
                                'Review your brief before submitting it.',
                                'Relisez votre demande avant de l’envoyer.',
                            )}
                        </p>
                        <section className="next-tools">
                            <h3>
                                {t(
                                    'Keep working for free',
                                    'Continuer gratuitement',
                                )}
                            </h3>
                            <a href={worksheet} download>
                                <Glyph name="file" size={22} />
                                {t(
                                    'Download the identity worksheet (.docx)',
                                    'Télécharger la fiche d’identité (.docx)',
                                )}
                            </a>
                            <a href={'/' + lang + '/develop/'}>
                                <Glyph name="plans" size={22} />
                                {t('Map a workflow', 'Décrire un processus')}
                            </a>
                            <a href={'/' + lang + '/deploy/'}>
                                <Glyph name="rocket" size={22} />
                                {t(
                                    'Check launch readiness',
                                    'Vérifier les préparatifs du lancement',
                                )}
                            </a>
                        </section>
                        <button
                            type="button"
                            className="text-link"
                            data-restart
                        >
                            {t('Start over', 'Recommencer')}
                        </button>
                    </article>
                </div>
            </section>
        </SiteLayout>
    );
}
DiscoverPage.layout = ownLayout;
