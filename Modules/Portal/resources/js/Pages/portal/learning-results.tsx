import { Head, Link, router } from '@inertiajs/react';
import {
    Award,
    ClipboardCheck,
    GraduationCap,
    FileText,
    ShieldCheck,
    Printer,
    Download,
    Search,
    ChevronLeft,
    ChevronRight,
} from 'lucide-react';
import { useState } from 'react';
import { ClientShell } from '../../Components/ClientShell';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { TabList } from '@/components/design-system/TabList';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT, msg } from '@/lib/i18n';
import type { Transcript } from '@/components/design-system/LearningTranscriptContent';
import type { Credential } from '@/components/design-system/LearningCredentialCards';
import {
    LearningCompletionEvidence,
    type CompletionView,
} from '@/components/design-system/LearningCompletionEvidence';
import '@Modules/Portal/resources/css/learning-results.css';

type Tab = 'results' | 'certificates' | 'transcript';
type Course = {
    grantId: number;
    course: string;
    locale: string;
    startsAt: string;
    endsAt: string | null;
    recordId: number | null;
};
type Results = {
    courses: Course[];
    courseTotal: number;
    coursePage: number;
    courseLastPage: number;
    search: string;
    tab: Tab;
    selected: Course | null;
    summary: {
        released: number;
        passed: number;
        latestScore: number | null;
        releasedAt: string | null;
    } | null;
    transcript: Transcript | null;
    document: {
        id: number;
        reference: string;
        recordedAt: string;
        evidence: CompletionView;
        reviewNeeded: boolean;
        credentials: Credential[];
    } | null;
};
const states: Record<string, string> = {
    passed: msg('Passed'),
    not_passed: msg('Not passed'),
    pending: msg('Pending'),
    expired: msg('Expired'),
    recorded: msg('Recorded'),
    valid: msg('Valid certificate'),
    review_required: msg('Review required'),
    withdrawn: msg('Withdrawn'),
    superseded: msg('Superseded'),
    failed: msg('Certificate rendering failed'),
    unavailable: msg('Certificate file unavailable'),
};
function ResultState({ state }: { state: string }) {
    const { t } = useT();
    return (
        <span className="learner-result-state" data-status={state}>
            {t(states[state] ?? 'Pending')}
        </span>
    );
}
function CertificateCard({
    doc,
    grant,
}: {
    doc: NonNullable<Results['document']>;
    grant: number;
}) {
    const { t } = useT(),
        f = useFormat(),
        [selected, setSelected] = useState(doc.credentials[0]?.id ?? null),
        [failed, setFailed] = useState<number | null>(null);
    const cred =
            doc.credentials.find((c) => c.id === selected) ??
            doc.credentials[0],
        src = cred
            ? '/portal/learning/records/' + doc.id + '/certificate/' + cred.id
            : null;
    return (
        <Panel
            title={
                <span className="learner-results-heading">
                    <Award size={18} />
                    {t('Certificate record')}
                </span>
            }
            actions={
                <Link
                    className="learning-results-link"
                    href={'/portal/learning/records/' + doc.id}
                >
                    {t('Completion record')}
                </Link>
            }
        >
            {!!doc.credentials.length && doc.credentials.length > 1 && (
                <Combobox
                    label={t('Certificate')}
                    value={String(cred?.id ?? '')}
                    options={doc.credentials.map((c) => ({
                        value: String(c.id),
                        label: c.reference + ' · ' + f.date(c.issuedAt),
                    }))}
                    onChange={(v) => {
                        setSelected(Number(v));
                        setFailed(null);
                    }}
                />
            )}
            {cred ? (
                <>
                    <div className="learner-result-cert-meta">
                        <ResultState state={cred.status} />
                        <small>{f.date(cred.issuedAt)}</small>
                    </div>
                    {src && cred.artifactAvailable && failed !== cred.id ? (
                        <figure className="learner-result-certificate">
                            <img
                                src={src + '?preview=1'}
                                alt={t('Certificate preview')}
                                loading="lazy"
                                onError={() => setFailed(cred.id)}
                            />
                            <figcaption>{cred.reference}</figcaption>
                        </figure>
                    ) : (
                        <p>{t('Certificate preview unavailable')}</p>
                    )}
                    <div className="learner-result-cert-actions">
                        {cred.artifactAvailable && src && (
                            <a
                                className="v-button v-primary v-size-sm"
                                href={src}
                            >
                                <Download size={16} />
                                {t('Download certificate')}
                            </a>
                        )}
                        <a
                            className="v-button v-secondary v-size-sm"
                            href={cred.verificationPath}
                        >
                            <ShieldCheck size={16} />
                            {t('Verify certificate')}
                        </a>
                    </div>
                </>
            ) : (
                <p>{t('Not issued')}</p>
            )}
            <div className="learner-result-cert-details">
                <small>
                    {t('Completion record')}: {doc.reference}
                </small>
                <small>{f.date(doc.recordedAt)}</small>
                <Link
                    className="learning-results-link"
                    href={'/portal/learning/' + grant + '/transcript'}
                >
                    {t('Learning transcript')}
                </Link>
            </div>
        </Panel>
    );
}
export default function LearningResults({
    results,
    projects,
    commerceOrdersUrl,
}: {
    results: Results;
    projects: { url: string; name: string }[];
    commerceOrdersUrl: string | null;
}) {
    const { t } = useT(),
        f = useFormat(),
        [search, setSearch] = useState(results.search),
        selected = results.selected,
        path = '/portal/learning/results',
        summary = results.summary;
    function go(next: Record<string, string | number | null>) {
        router.get(
            path,
            {
                grant: selected?.grantId,
                search: results.search,
                coursePage: results.coursePage,
                page: results.transcript?.page ?? 1,
                tab: results.tab,
                ...next,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    }
    const transcriptLink = selected
        ? '/portal/learning/' + selected.grantId + '/transcript'
        : null;
    return (
        <ClientShell
            title={t('Learning results')}
            projects={projects}
            commerceOrdersUrl={commerceOrdersUrl}
        >
            <Head title={t('Learning results')} />
            <main className="learner-results-workspace">
                <Panel
                    title={
                        <span className="learner-results-heading">
                            <span className="v-icon-tile tone-green">
                                <GraduationCap size={22} />
                            </span>
                            {t('Learning results')}
                        </span>
                    }
                    description={t(
                        'Released assessments, certificates and learning transcripts.',
                    )}
                    actions={
                        <Link
                            className="learning-results-link"
                            href="/portal/learning"
                        >
                            {t('My learning')}
                        </Link>
                    }
                >
                    <div className="learner-results-toolbar">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                go({
                                    search,
                                    grant: null,
                                    coursePage: 1,
                                    page: 1,
                                });
                            }}
                        >
                            <input
                                aria-label={t('Search courses')}
                                placeholder={t('Search courses')}
                                value={search}
                                maxLength={100}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                            <Button
                                variant="icon"
                                type="submit"
                                size="sm"
                                aria-label={t('Search')}
                            >
                                <Search size={16} />
                            </Button>
                        </form>
                        {selected && (
                            <Combobox
                                label={t('Course')}
                                value={String(selected.grantId)}
                                options={results.courses.map((c) => ({
                                    value: String(c.grantId),
                                    label:
                                        c.course + ' · ' + f.date(c.startsAt),
                                }))}
                                onChange={(v) =>
                                    go({ grant: Number(v), page: 1 })
                                }
                            />
                        )}
                        {results.courseLastPage > 1 && (
                            <div className="learner-results-pages">
                                <Button
                                    variant="icon"
                                    size="sm"
                                    aria-label={t('Previous')}
                                    disabled={results.coursePage <= 1}
                                    onClick={() =>
                                        go({
                                            coursePage: results.coursePage - 1,
                                            grant: null,
                                            page: 1,
                                        })
                                    }
                                >
                                    <ChevronLeft size={16} />
                                </Button>
                                <small>
                                    {results.coursePage} /{' '}
                                    {results.courseLastPage}
                                </small>
                                <Button
                                    variant="icon"
                                    size="sm"
                                    aria-label={t('Next')}
                                    disabled={
                                        results.coursePage >=
                                        results.courseLastPage
                                    }
                                    onClick={() =>
                                        go({
                                            coursePage: results.coursePage + 1,
                                            grant: null,
                                            page: 1,
                                        })
                                    }
                                >
                                    <ChevronRight size={16} />
                                </Button>
                            </div>
                        )}
                    </div>
                </Panel>
                {selected && summary ? (
                    <>
                        <TabList<Tab>
                            id="learner-results"
                            label={t('Learning results')}
                            attached
                            value={results.tab}
                            onChange={(tab) => go({ tab, page: 1 })}
                            items={[
                                {
                                    id: 'results',
                                    label: t('Results'),
                                    icon: ClipboardCheck,
                                    panelId: 'learner-results-panel',
                                },
                                {
                                    id: 'certificates',
                                    label: t('Certificates'),
                                    icon: Award,
                                    panelId: 'learner-results-panel',
                                },
                                {
                                    id: 'transcript',
                                    label: t('Transcript'),
                                    icon: FileText,
                                    panelId: 'learner-results-panel',
                                },
                            ]}
                        />
                        <section
                            id="learner-results-panel"
                            role="tabpanel"
                            aria-labelledby={
                                'learner-results-tab-' + results.tab
                            }
                            className="learner-results-grid"
                        >
                            <div className="learner-results-left">
                                <Panel
                                    title={
                                        <span className="learner-results-heading">
                                            <ClipboardCheck size={19} />
                                            {selected.course}
                                        </span>
                                    }
                                    actions={
                                        <span
                                            className="learner-result-state"
                                            data-status="valid"
                                        >
                                            <ShieldCheck size={15} />
                                            {t('Released results')}
                                        </span>
                                    }
                                >
                                    <div className="learner-result-metrics">
                                        <div>
                                            <small>
                                                {t('Released results')}
                                            </small>
                                            <strong>
                                                {f.number(summary.released)}
                                            </strong>
                                        </div>
                                        <div>
                                            <small>{t('Passed')}</small>
                                            <strong>
                                                {f.number(summary.passed)}
                                            </strong>
                                        </div>
                                        <div>
                                            <small>
                                                {t('Latest released score')}
                                            </small>
                                            <strong>
                                                {summary.latestScore === null
                                                    ? '—'
                                                    : f.number(
                                                          summary.latestScore /
                                                              100,
                                                      ) + '%'}
                                            </strong>
                                        </div>
                                    </div>
                                    {results.tab === 'certificates' ? (
                                        <>
                                            <p>
                                                {results.document
                                                    ? t('Completion recorded')
                                                    : t('No completion record')}
                                            </p>
                                            {results.document && (
                                                <Link
                                                    className="learning-results-link"
                                                    href={
                                                        '/portal/learning/records/' +
                                                        results.document.id
                                                    }
                                                >
                                                    {t('Completion record')}
                                                </Link>
                                            )}
                                        </>
                                    ) : (
                                        <>
                                            <div className="learner-results-table">
                                                <table>
                                                    <thead>
                                                        <tr>
                                                            <th>
                                                                {t(
                                                                    'Assessment',
                                                                )}
                                                            </th>
                                                            <th>
                                                                {t('Status')}
                                                            </th>
                                                            <th>
                                                                {t('Score')}
                                                            </th>
                                                            <th>
                                                                {t('Released')}
                                                            </th>
                                                        </tr>
                                                    </thead>
                                                    <tbody>
                                                        {results.transcript?.rows.map(
                                                            (row) => (
                                                                <tr
                                                                    key={row.id}
                                                                >
                                                                    <td>
                                                                        <strong>
                                                                            {
                                                                                row.title
                                                                            }
                                                                        </strong>
                                                                        <small>
                                                                            {row.locale.toUpperCase()}{' '}
                                                                            ·{' '}
                                                                            {t(
                                                                                'Attempt',
                                                                            )}{' '}
                                                                            {f.number(
                                                                                row.attempt,
                                                                            )}
                                                                        </small>
                                                                    </td>
                                                                    <td>
                                                                        <ResultState
                                                                            state={
                                                                                row.status
                                                                            }
                                                                        />
                                                                    </td>
                                                                    <td>
                                                                        {row.score ===
                                                                        null ? (
                                                                            '—'
                                                                        ) : (
                                                                            <span className="learner-result-score">
                                                                                <strong>
                                                                                    {f.number(
                                                                                        row.score /
                                                                                            100,
                                                                                    )}
                                                                                    %
                                                                                </strong>
                                                                                <progress
                                                                                    max={
                                                                                        10000
                                                                                    }
                                                                                    value={
                                                                                        row.score
                                                                                    }
                                                                                    aria-label={t(
                                                                                        'Score',
                                                                                    )}
                                                                                />
                                                                            </span>
                                                                        )}
                                                                    </td>
                                                                    <td>
                                                                        {row.releasedAt
                                                                            ? f.date(
                                                                                  row.releasedAt,
                                                                              )
                                                                            : '—'}
                                                                    </td>
                                                                </tr>
                                                            ),
                                                        )}
                                                    </tbody>
                                                </table>
                                                {!results.transcript?.rows
                                                    .length && (
                                                    <p>
                                                        {t(
                                                            'No assessment results',
                                                        )}
                                                    </p>
                                                )}
                                            </div>
                                            {results.transcript &&
                                                results.transcript.lastPage >
                                                    1 && (
                                                    <div className="learner-results-pages">
                                                        <Button
                                                            variant="icon"
                                                            size="sm"
                                                            aria-label={t(
                                                                'Previous',
                                                            )}
                                                            disabled={
                                                                results
                                                                    .transcript
                                                                    .page <= 1
                                                            }
                                                            onClick={() =>
                                                                go({
                                                                    page:
                                                                        results
                                                                            .transcript!
                                                                            .page -
                                                                        1,
                                                                })
                                                            }
                                                        >
                                                            <ChevronLeft
                                                                size={16}
                                                            />
                                                        </Button>
                                                        <small>
                                                            {
                                                                results
                                                                    .transcript
                                                                    .page
                                                            }{' '}
                                                            /{' '}
                                                            {
                                                                results
                                                                    .transcript
                                                                    .lastPage
                                                            }
                                                        </small>
                                                        <Button
                                                            variant="icon"
                                                            size="sm"
                                                            aria-label={t(
                                                                'Next',
                                                            )}
                                                            disabled={
                                                                results
                                                                    .transcript
                                                                    .page >=
                                                                results
                                                                    .transcript
                                                                    .lastPage
                                                            }
                                                            onClick={() =>
                                                                go({
                                                                    page:
                                                                        results
                                                                            .transcript!
                                                                            .page +
                                                                        1,
                                                                })
                                                            }
                                                        >
                                                            <ChevronRight
                                                                size={16}
                                                            />
                                                        </Button>
                                                    </div>
                                                )}
                                            {transcriptLink && (
                                                <div className="learner-result-cert-actions">
                                                    <Link
                                                        className="v-button v-secondary v-size-sm"
                                                        href={transcriptLink}
                                                    >
                                                        <FileText size={16} />
                                                        {t(
                                                            'Learning transcript',
                                                        )}
                                                    </Link>
                                                    <a
                                                        className="v-button v-secondary v-size-sm"
                                                        href={
                                                            transcriptLink +
                                                            '?print=1&page=' +
                                                            (results.transcript
                                                                ?.page ?? 1)
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                    >
                                                        <Printer size={16} />
                                                        {t(
                                                            'Print transcript page',
                                                        )}
                                                    </a>
                                                </div>
                                            )}
                                        </>
                                    )}
                                </Panel>
                                {results.document && (
                                    <div className="learner-recorded-evidence">
                                        {results.document.reviewNeeded && (
                                            <p
                                                role="status"
                                                className="learner-result-state"
                                                data-status="review_required"
                                            >
                                                {t(
                                                    'Evidence changed · review required',
                                                )}
                                            </p>
                                        )}
                                        <LearningCompletionEvidence
                                            evidence={results.document.evidence}
                                            title={t('Recorded evidence')}
                                        />
                                    </div>
                                )}
                            </div>
                            <div className="learner-results-right">
                                {results.document ? (
                                    <CertificateCard
                                        key={results.document.id}
                                        doc={results.document}
                                        grant={selected.grantId}
                                    />
                                ) : (
                                    <Panel title={t('Certificates')}>
                                        <p>{t('No completion record')}</p>
                                    </Panel>
                                )}
                            </div>
                        </section>
                    </>
                ) : (
                    <Panel title={t('Learning results')}>
                        <p>{t('No learner records')}</p>
                    </Panel>
                )}
            </main>
        </ClientShell>
    );
}
