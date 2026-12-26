import { Head, Link, router } from '@inertiajs/react';
import {
    Award,
    CircleCheck,
    Clock3,
    FileText,
    Ban,
    Search,
    ChevronLeft,
    ChevronRight,
    GraduationCap,
    Layers3,
} from 'lucide-react';
import { useState } from 'react';
import { Metrics } from '@/components/design-system/OperationsKit';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import {
    LearningCredentialCards,
    type Credential,
} from '@/components/design-system/LearningCredentialCards';
import {
    LearningCompletionEvidence,
    type CompletionView,
} from '@/components/design-system/LearningCompletionEvidence';
import { useT, msg } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';
import '@Modules/Learning/resources/css/learning-certificates.css';

type Row = {
    grantId: number;
    learner: string;
    course: string;
    locale: string;
    reference: string | null;
    state: string;
    recordedAt: string;
    issuedAt: string | null;
};
type Desk = {
    stats: {
        recorded: number;
        rendered: number;
        unissued: number;
        processing: number;
        withdrawn: number;
    };
    rows: Row[];
    selected: {
        grantId: number;
        learner: string;
        course: string;
        issuer: string;
        locale: string;
        reference: string;
        recordedAt: string;
        evidence: CompletionView;
        reviewNeeded: boolean;
        credential: Credential | null;
    } | null;
    total: number;
    page: number;
    lastPage: number;
    search: string;
    state: string;
};
const states: Record<string, string> = {
    all: msg('All statuses'),
    ready: msg('Rendered'),
    unissued: msg('Not issued'),
    pending: msg('Preparing certificate'),
    failed: msg('Certificate rendering failed'),
    withdrawn: msg('Withdrawn'),
};
export default function Certificates({
    organization,
    desk,
}: {
    organization: Organization;
    desk: Desk;
}) {
    const { t } = useT(),
        f = useFormat(),
        [search, setSearch] = useState(desk.search),
        base = '/work/' + organization.slug + '/learning',
        path = base + '/certificates',
        row = desk.selected;
    const go = (next: {
        search?: string;
        state?: string;
        page?: number;
        grant?: number;
    }) =>
        router.get(
            path,
            {
                search: desk.search,
                state: desk.state,
                page: desk.page,
                ...next,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    return (
        <main className="learning-workspace learning-certificates op">
            <Head title={t('Certificates')} />
            <Panel
                title={
                    <span className="learning-certificate-heading">
                        <Award size={22} />
                        {t('Certificates')}
                    </span>
                }
                actions={
                    <span className="learning-certificate-heading">
                        <Link
                            className="learning-link"
                            href={base + '/records'}
                        >
                            {t('Learner records')}
                        </Link>
                        <Link
                            className="v-button v-secondary v-size-sm"
                            href={base + '/certificates/templates'}
                        >
                            <Layers3 size={16} />
                            {t('Template studio')}
                        </Link>
                    </span>
                }
            >
                <Metrics
                    items={[
                        [
                            t('Completion recorded'),
                            f.number(desk.stats.recorded),
                            GraduationCap,
                        ],
                        [
                            t('Rendered'),
                            f.number(desk.stats.rendered),
                            CircleCheck,
                        ],
                        [
                            t('Not issued'),
                            f.number(desk.stats.unissued),
                            FileText,
                        ],
                        [
                            t('Processing'),
                            f.number(desk.stats.processing),
                            Clock3,
                        ],
                        [t('Withdrawn'), f.number(desk.stats.withdrawn), Ban],
                    ]}
                />
            </Panel>
            <div className="learning-certificate-desk">
                <Panel
                    title={t('Certificate register')}
                    actions={<small>{f.number(desk.total)}</small>}
                    className="learning-certificate-register"
                >
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            go({ search, page: 1 });
                        }}
                        className="learning-certificate-search"
                    >
                        <input
                            aria-label={t('Search learners or courses')}
                            placeholder={t('Search learners or courses')}
                            value={search}
                            maxLength={100}
                            onChange={(e) => setSearch(e.target.value)}
                        />
                        <Button
                            variant="icon"
                            size="sm"
                            type="submit"
                            aria-label={t('Search')}
                        >
                            <Search size={16} />
                        </Button>
                    </form>
                    <Combobox
                        label={t('Status')}
                        value={desk.state}
                        options={Object.entries(states).map(
                            ([value, label]) => ({ value, label: t(label) }),
                        )}
                        onChange={(state) => go({ state, page: 1 })}
                    />
                    <ul className="learning-certificate-register-list">
                        {desk.rows.map((item) => (
                            <li key={item.grantId}>
                                <Link
                                    href={
                                        path +
                                        '?' +
                                        new URLSearchParams({
                                            search: desk.search,
                                            state: desk.state,
                                            page: String(desk.page),
                                            grant: String(item.grantId),
                                        }).toString()
                                    }
                                    preserveScroll
                                    preserveState
                                    aria-current={
                                        row?.grantId === item.grantId
                                            ? 'page'
                                            : undefined
                                    }
                                    data-active={row?.grantId === item.grantId}
                                >
                                    <span className="learning-certificate-person">
                                        {item.learner
                                            .split(/\s+/)
                                            .slice(0, 2)
                                            .map((part) => part[0])
                                            .join('')
                                            .toUpperCase()}
                                    </span>
                                    <span className="learning-certificate-label">
                                        <strong>{item.learner}</strong>
                                        <small>{item.course}</small>
                                        <small>
                                            {f.date(
                                                item.issuedAt ??
                                                    item.recordedAt,
                                            )}{' '}
                                            · {item.locale.toUpperCase()}
                                        </small>
                                    </span>
                                    <span
                                        className="learning-certificate-state"
                                        data-state={item.state}
                                    >
                                        {t(states[item.state] ?? 'Pending')}
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                    {desk.rows.length === 0 && (
                        <p>{t('No certificate records found')}</p>
                    )}
                    <div className="learning-certificate-page">
                        <Button
                            size="sm"
                            variant="icon"
                            aria-label={t('Previous')}
                            disabled={desk.page <= 1}
                            onClick={() => go({ page: desk.page - 1 })}
                        >
                            <ChevronLeft size={17} />
                        </Button>
                        <small>
                            {t('Page')} {desk.page} / {desk.lastPage}
                        </small>
                        <Button
                            size="sm"
                            variant="icon"
                            aria-label={t('Next')}
                            disabled={desk.page >= desk.lastPage}
                            onClick={() => go({ page: desk.page + 1 })}
                        >
                            <ChevronRight size={17} />
                        </Button>
                    </div>
                </Panel>
                {row ? (
                    <>
                        <LearningCredentialCards
                            credentials={row.credential ? [row.credential] : []}
                            base={
                                base +
                                '/completions/' +
                                row.grantId +
                                '/certificate'
                            }
                        />
                        <aside className="learning-certificate-inspector">
                            <Panel title={t('Certificate record')}>
                                <strong>{row.learner}</strong>
                                <p>{row.course}</p>
                                <dl>
                                    <dt>{t('Issuer')}</dt>
                                    <dd>{row.issuer}</dd>
                                    <dt>{t('Language')}</dt>
                                    <dd>{row.locale.toUpperCase()}</dd>
                                    {row.credential?.design && (
                                        <>
                                            <dt>{t('Certificate design')}</dt>
                                            <dd>
                                                {row.credential.design.label} ·
                                                v{row.credential.design.version}
                                            </dd>
                                        </>
                                    )}
                                    <dt>{t('Completion record')}</dt>
                                    <dd>{f.date(row.recordedAt)}</dd>
                                    <dt>{t('Reference')}</dt>
                                    <dd>{row.reference}</dd>
                                </dl>
                                {row.reviewNeeded && (
                                    <p className="learning-evidence-warning">
                                        {t(
                                            'Evidence changed · review required',
                                        )}
                                    </p>
                                )}
                                <Link
                                    className="learning-link"
                                    href={base + '/completions/' + row.grantId}
                                >
                                    {t('Manage certificate')}
                                </Link>
                                <Link
                                    className="learning-link"
                                    href={
                                        base +
                                        '/completions/' +
                                        row.grantId +
                                        '/transcript'
                                    }
                                >
                                    {t('Learning transcript')}
                                </Link>
                            </Panel>
                            <LearningCompletionEvidence
                                evidence={row.evidence}
                                title={t('Recorded evidence')}
                            />
                        </aside>
                    </>
                ) : (
                    <Panel title={t('Certificates')}>
                        <p>{t('No certificate records found')}</p>
                    </Panel>
                )}
            </div>
        </main>
    );
}
