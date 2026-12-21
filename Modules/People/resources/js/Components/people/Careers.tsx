import { useState } from 'react';
import { Glyph } from '@/pages/site/components/Glyph';
import { today, type Ctx, type Job } from './people-model';

const published = (j: Job) =>
    j.status === 'Published' && (!j.closing || j.closing >= today());

function RoleFacts({ role }: { role: Job }) {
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
                        Apply by{' '}
                        <time dateTime={role.closing}>{role.closing}</time>
                    </>
                ) : (
                    'Open until filled'
                )}
            </span>
        </div>
    );
}

/** Staff view of the public vacancy board, with applications recorded in Hiring. */
export function Careers({ c }: { c: Ctx }) {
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
        ? 'Application received'
        : role
          ? role.title
          : 'Open positions';
    return (
        <main className="suite people-desk hr-careers">
            <div className="hr-careers-cover">
                <span>Careers · {c.organization.name}</span>
                <h1>Make everyday work easier.</h1>
                <p>
                    Help institutions connect the spaces, software and everyday
                    tools their teams rely on.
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
                        {applied ? 'View open positions' : 'All open positions'}
                    </button>
                )}
                <div className="vac-head">
                    <h2 id="vac-title" tabIndex={-1}>
                        {title}
                    </h2>
                    {!applied && (
                        <span>
                            <Glyph name="shield" size={17} />
                            Published on the public careers page
                        </span>
                    )}
                </div>
                {applied ? (
                    <div className="vac-card vac-result" role="status">
                        <Glyph name="check" size={36} />
                        <div>
                            <h3>{applied}</h3>
                            <p>
                                The application is now in the hiring pipeline
                                for review.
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
                            <h3>What we look for</h3>
                            <ul>
                                {role.criteria.map((item) => (
                                    <li key={item}>
                                        <Glyph name="check" size={18} />
                                        {item}
                                    </li>
                                ))}
                            </ul>
                            <h3>Interview stages</h3>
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
                                <h3 id="apply-title">Record an application</h3>
                                <p>
                                    Enter an application received for this role.
                                    It joins the hiring pipeline at the first
                                    interview stage.
                                </p>
                                <label>
                                    Full name
                                    <input
                                        name="name"
                                        type="text"
                                        required
                                        maxLength={100}
                                    />
                                </label>
                                <label>
                                    Email address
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
                                    Portfolio reference (optional)
                                    <input
                                        name="reference"
                                        type="text"
                                        maxLength={250}
                                    />
                                </label>
                                {error && <p role="alert">{error}</p>}
                                <button className="vac-primary" type="submit">
                                    <Glyph name="file" size={18} />
                                    Record application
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
                                    aria-label="Search positions"
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Role, team or location"
                                />
                                {query && (
                                    <button
                                        type="button"
                                        className="vac-all"
                                        onClick={() => setQuery('')}
                                    >
                                        Clear search
                                    </button>
                                )}
                            </div>
                        )}
                        {!matches.length && (
                            <p role="status">
                                {jobs.length
                                    ? 'No positions match your search.'
                                    : 'No positions are currently open. Publish a position from Hiring.'}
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
                                    aria-label={
                                        'View ' + job.title + ' and apply'
                                    }
                                    onClick={() => select(job.id)}
                                >
                                    <Glyph name="pen" size={18} />
                                    View role and apply
                                </button>
                            </article>
                        ))}
                    </>
                )}
            </section>
        </main>
    );
}
