import { usePage } from '@inertiajs/react';
import { submissionHeaders } from '../lib/submission';
import { useEffect, useState, useRef, type SubmitEvent } from 'react';
import type { Job } from '../lib/model';
import { careerText } from '../lib/careersText';
import { Glyph } from './Glyph';

type Posting = Omit<Job, 'status'>;
type Translator = ReturnType<typeof careerText>;

function RoleFacts({ role, t }: { role: Posting; t: Translator }) {
    return (
        <div className="vac-facts">
            {role.unit && (
                <span>
                    <Glyph name="briefcase" size={17} />
                    {t(role.unit)}
                </span>
            )}
            {role.location && (
                <span>
                    <Glyph name="map" size={17} />
                    {t(role.location)}
                </span>
            )}
            <span>
                <Glyph name="calendar" size={17} />
                {role.closing ? (
                    <>
                        {t('Apply by')}{' '}
                        <time dateTime={role.closing} data-date={role.closing}>
                            {role.closing}
                        </time>
                    </>
                ) : (
                    t('Open until filled')
                )}
            </span>
        </div>
    );
}

function Application({
    role,
    t,
    complete,
}: {
    role: Posting;
    t: Translator;
    complete: () => void;
}) {
    const [working, setWorking] = useState(false);
    const [error, setError] = useState('');
    const mounted = useRef(false);
    useEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);

    async function submit(e: SubmitEvent<HTMLFormElement>) {
        e.preventDefault();
        if (working) return;
        const data = new FormData(e.currentTarget);
        setWorking(true);
        setError('');
        try {
            const response = await fetch(
                '/' + document.documentElement.lang + '/careers/apply',
                {
                    method: 'POST',
                    headers: submissionHeaders(),
                    body: JSON.stringify({
                        ...Object.fromEntries(data),
                        job: role.id,
                    }),
                },
            );
            if (response.ok && (await response.json()).ok) {
                if (mounted.current) complete();
                return;
            }
            setError(
                t(
                    response.status === 429
                        ? 'Too many attempts. Wait a moment and try again. Your answers are still here.'
                        : response.status === 409
                          ? 'The workspace is busy. Please submit again.'
                          : response.status === 413
                            ? 'Please shorten your answers.'
                            : 'Check your details, the deadline and whether you have already applied for this role.',
                ),
            );
        } catch {
            setError(
                t(
                    'The connection was interrupted. Your details are still here.',
                ),
            );
        } finally {
            setWorking(false);
        }
    }
    return (
        <form
            className="vac-card vac-form"
            autoComplete="off"
            onSubmit={submit}
            aria-busy={working}
            aria-labelledby="apply-title"
        >
            <h3 id="apply-title">{t('Apply for this role')}</h3>
            <label>
                {t('Full name')}
                <input
                    name="name"
                    type="text"
                    required
                    maxLength={100}
                    readOnly={working}
                />
            </label>
            <label>
                {t('Email address')}
                <input
                    name="email"
                    type="email"
                    dir="ltr"
                    required
                    maxLength={250}
                    placeholder="candidate@example.org"
                    readOnly={working}
                />
            </label>
            <label>
                {t('Phone (optional)')}
                <input
                    name="phone"
                    type="tel"
                    maxLength={32}
                    readOnly={working}
                />
            </label>
            <label>
                {t('Relevant experience')}
                <textarea
                    name="note"
                    rows={4}
                    required
                    maxLength={1800}
                    readOnly={working}
                    placeholder={t(
                        'Describe a project and how your contribution helped someone.',
                    )}
                />
            </label>
            <label>
                {t('Portfolio reference (optional)')}
                <input
                    name="reference"
                    type="text"
                    maxLength={250}
                    readOnly={working}
                />
            </label>
            {error && <p role="alert">{error}</p>}
            <button className="vac-primary" type="submit" disabled={working}>
                <Glyph name="file" size={18} />
                {t(working ? 'Saving…' : 'Submit application')}
            </button>
        </form>
    );
}

function requestedJob(url: string) {
    return new URL(url, 'http://localhost').searchParams.get('job') || '';
}

export function OpenRoles({
    lang,
    publicPage = false,
}: {
    lang: 'en' | 'fr';
    publicPage?: boolean;
}) {
    const t = careerText(lang);
    const { props, url } = usePage<{ vacancies: Posting[] }>();
    const jobs = props.vacancies;
    const [choice, setChoice] = useState(() =>
        publicPage ? requestedJob(url) : '',
    );
    const [applied, setApplied] = useState('');
    const [query, setQuery] = useState('');
    const heading = useRef<HTMLHeadingElement>(null);
    const shouldFocus = useRef(!!choice);
    const role = jobs?.find((j) => j.id === choice);

    useEffect(() => {
        if (!publicPage) return;
        const restore = () => {
            setChoice(requestedJob(window.location.href));
            setApplied('');
            shouldFocus.current = true;
        };
        window.addEventListener('popstate', restore);
        return () => window.removeEventListener('popstate', restore);
    }, [publicPage]);

    useEffect(() => {
        if (!jobs || !shouldFocus.current) return;
        heading.current?.focus({ preventScroll: true });
        heading.current?.scrollIntoView({ block: 'start' });
        shouldFocus.current = false;
    }, [choice, applied, jobs]);

    function select(id: string) {
        shouldFocus.current = true;
        setChoice(id);
        setApplied('');
        if (publicPage) {
            const url = new URL(location.href);
            if (id) url.searchParams.set('job', id);
            else url.searchParams.delete('job');
            history.pushState(null, '', url);
        }
    }

    const matches = jobs?.filter((j) =>
        [j.title, j.unit, j.location].some((text) =>
            t(text)
                .toLocaleLowerCase()
                .includes(query.trim().toLocaleLowerCase()),
        ),
    );
    const title = applied
        ? t('Application received')
        : role
          ? t(role.title)
          : t('Open positions');
    return (
        <section className="vac-board" aria-labelledby="vac-title">
            {(role || choice || applied) && (
                <button
                    type="button"
                    className="vac-all"
                    onClick={() => select('')}
                >
                    <Glyph name="briefcase" size={18} />
                    {t(applied ? 'View open positions' : 'All open positions')}
                </button>
            )}
            <div className="vac-head">
                <h2 id="vac-title" tabIndex={-1} ref={heading}>
                    {title}
                </h2>
            </div>
            {applied ? (
                <div className="vac-card vac-result" role="status">
                    <Glyph name="check" size={36} />
                    <div>
                        <h3>{t(applied)}</h3>
                        <p>
                            {t(
                                'The hiring team can now review your application.',
                            )}
                        </p>
                    </div>
                </div>
            ) : role ? (
                <div className="vac-detail">
                    <article>
                        <RoleFacts role={role} t={t} />
                        <button
                            type="button"
                            className="vac-all vac-jump"
                            onClick={() =>
                                document
                                    .querySelector<HTMLInputElement>(
                                        '.vac-form input[name="name"]',
                                    )
                                    ?.focus()
                            }
                        >
                            <Glyph name="pen" size={17} />
                            {t('Go to application')}
                        </button>
                        {role.description
                            .split(/\n\s*\n/)
                            .map((paragraph, i) => (
                                <p key={i}>{t(paragraph.trim())}</p>
                            ))}
                        <h3>{t('What we look for')}</h3>
                        <ul>
                            {role.criteria.map((item, i) => (
                                <li key={i}>
                                    <Glyph name="check" size={18} />
                                    {t(item)}
                                </li>
                            ))}
                        </ul>
                        <h3>{t('Interview stages')}</h3>
                        <ol>
                            {role.stages.map((item, i) => (
                                <li key={i}>
                                    <span>{i + 1}</span>
                                    {t(item)}
                                </li>
                            ))}
                        </ol>
                    </article>
                    <Application
                        key={role.id}
                        role={role}
                        t={t}
                        complete={() => {
                            shouldFocus.current = true;
                            setApplied(role.title);
                        }}
                    />
                </div>
            ) : (
                <>
                    {choice && (
                        <p role="status">
                            {t('This role is no longer available.')}
                        </p>
                    )}
                    {jobs.length > 3 && (
                        <div className="vac-search">
                            <input
                                type="search"
                                aria-label={t('Search positions')}
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder={t('Role, team or location')}
                            />
                            {query && (
                                <button
                                    type="button"
                                    className="vac-all"
                                    onClick={() => setQuery('')}
                                >
                                    {t('Clear search')}
                                </button>
                            )}
                        </div>
                    )}
                    {!matches?.length && (
                        <p role="status">
                            {t(
                                jobs.length
                                    ? 'No positions match your search.'
                                    : 'No positions are currently open. Check back for new postings.',
                            )}
                        </p>
                    )}
                    {matches?.map((job) => (
                        <article key={job.id} className="vac-card vac-listing">
                            <div>
                                <h3>{t(job.title)}</h3>
                                <RoleFacts role={job} t={t} />
                                <p>
                                    {t(
                                        job.description
                                            .split(/\n\s*\n/)[0]
                                            .trim(),
                                    )}
                                </p>
                            </div>
                            <button
                                type="button"
                                className="vac-primary"
                                aria-label={
                                    lang === 'fr'
                                        ? 'Voir le poste de ' +
                                          t(job.title) +
                                          ' et postuler'
                                        : 'View ' + job.title + ' and apply'
                                }
                                onClick={() => select(job.id)}
                            >
                                <Glyph name="pen" size={18} />
                                {t('View role and apply')}
                            </button>
                        </article>
                    ))}
                </>
            )}
        </section>
    );
}
