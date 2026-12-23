import { useState } from 'react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Glyph } from '@/pages/site/components/Glyph';
import { today, type Ctx, type Job } from './people-model';

const published = (j: Job) =>
    j.status === 'Published' && (!j.closing || j.closing >= today());

function RoleFacts({ role }: { role: Job }) {
    const { t } = useT();
    const formatter = useFormat();
    return (
        <div className="vac-facts">
            <span>
                <Glyph name="briefcase" size={17} />
                {role.unit}
            </span>
            <span>
                <Glyph name="map" size={17} />
                {role.location}
            </span>
            <span>
                <Glyph name="calendar" size={17} />
                {role.closing ? (
                    <>
                        {t('Apply by')}{' '}
                        <time dateTime={role.closing}>
                            {formatter.date(role.closing)}
                        </time>
                    </>
                ) : (
                    t('Open until filled')
                )}
            </span>
        </div>
    );
}

/** Staff view of the public vacancy board, with applications recorded in Hiring. */
export function Careers({ c }: { c: Ctx }) {
    const { t } = useT();
    const jobs = c.jobs.filter(published);
    const [choice, setChoice] = useState<number | null>(Number(c.open) || null);
    const [query, setQuery] = useState('');
    const [error, setError] = useState('');
    const [applied, setApplied] = useState('');
    const role = jobs.find((j) => j.id === choice);
    const matches = jobs.filter((j) =>
        [j.title, j.unit, j.location].some((text) =>
            text.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()),
        ),
    );
    const select = (id: number | null) => {
        setChoice(id);
        setApplied('');
        setError('');
    };
    const title = applied
        ? t('Application received')
        : role
          ? role.title
          : t('Open positions');
    return (
        <main className="suite people-desk hr-careers">
            <div className="hr-careers-cover">
                <span>
                    {t('Careers')} · {c.organization.name}
                </span>
                <h1>{t('Make everyday work easier.')}</h1>
                <p>
                    {t(
                        'Help institutions connect the spaces, software and everyday tools their teams rely on.',
                    )}
                </p>
            </div>
            <section className="vac-board" aria-labelledby="vac-title">
                {(role || applied) && (
                    <button
                        type="button"
                        className="vac-all"
                        onClick={() => select(null)}
                    >
                        <Glyph name="briefcase" size={18} />
                        {applied
                            ? t('View open positions')
                            : t('All open positions')}
                    </button>
                )}
                <div className="vac-head">
                    <h2 id="vac-title" tabIndex={-1}>
                        {title}
                    </h2>
                    {!applied && (
                        <span>
                            <Glyph name="shield" size={17} />
                            {t('Published on the public careers page')}
                        </span>
                    )}
                </div>
                {applied ? (
                    <div className="vac-card vac-result" role="status">
                        <Glyph name="check" size={36} />
                        <div>
                            <h3>{applied}</h3>
                            <p>
                                {t(
                                    'The application is now in the hiring pipeline for review.',
                                )}
                            </p>
                        </div>
                    </div>
                ) : role ? (
                    <div className="vac-detail">
                        <article>
                            <RoleFacts role={role} />
                            {role.description
                                .split(/\n\s*\n/)
                                .map((paragraph, i) => (
                                    <p key={i}>{paragraph.trim()}</p>
                                ))}
                            <h3>{t('What we look for')}</h3>
                            <ul>
                                {role.criteria.map((item) => (
                                    <li key={item}>
                                        <Glyph name="check" size={18} />
                                        {item}
                                    </li>
                                ))}
                            </ul>
                            <h3>{t('Interview stages')}</h3>
                            <ol>
                                {role.stages.map((item, i) => (
                                    <li key={item.id}>
                                        <span>{i + 1}</span>
                                        {item.name}
                                    </li>
                                ))}
                            </ol>
                        </article>
                        {c.hr && (
                            <form
                                className="vac-card vac-form"
                                autoComplete="off"
                                aria-labelledby="apply-title"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    const f = new FormData(e.currentTarget);
                                    c.post(
                                        '/vacancies/' +
                                            role.id +
                                            '/applications',
                                        {
                                            full_name: f.get('name'),
                                            email: f.get('email'),
                                            source: 'Careers page',
                                            portfolio: f.get('reference'),
                                        },
                                        (ok, message) =>
                                            ok
                                                ? setApplied(role.title)
                                                : setError(message),
                                    );
                                }}
                            >
                                <h3 id="apply-title">
                                    {t('Record an application')}
                                </h3>
                                <p>
                                    {t(
                                        'Enter an application received for this role. It joins the hiring pipeline at the first interview stage.',
                                    )}
                                </p>
                                <label>
                                    {t('Full name')}
                                    <input
                                        name="name"
                                        type="text"
                                        required
                                        maxLength={100}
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
                                    />
                                </label>
                                <label>
                                    {t('Portfolio reference (optional)')}
                                    <input
                                        name="reference"
                                        type="text"
                                        maxLength={250}
                                    />
                                </label>
                                {error && <p role="alert">{error}</p>}
                                <button className="vac-primary" type="submit">
                                    <Glyph name="file" size={18} />
                                    {t('Record application')}
                                </button>
                            </form>
                        )}
                    </div>
                ) : (
                    <>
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
                        {!matches.length && (
                            <p role="status">
                                {jobs.length
                                    ? t('No positions match your search.')
                                    : t(
                                          'No positions are currently open. Publish a position from Hiring.',
                                      )}
                            </p>
                        )}
                        {matches.map((job) => (
                            <article
                                key={job.id}
                                className="vac-card vac-listing"
                            >
                                <div>
                                    <h3>{job.title}</h3>
                                    <RoleFacts role={job} />
                                    <p>
                                        {job.description
                                            .split(/\n\s*\n/)[0]
                                            .trim()}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    className="vac-primary"
                                    aria-label={t('View :role and apply', {
                                        role: job.title,
                                    })}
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
        </main>
    );
}
