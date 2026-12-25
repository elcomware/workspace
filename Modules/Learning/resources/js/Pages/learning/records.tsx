import { Head, Link, router } from '@inertiajs/react';
import {
    UsersRound,
    CircleCheck,
    CalendarClock,
    GraduationCap,
    FileText,
} from 'lucide-react';
import { Metrics } from '@/components/design-system/OperationsKit';
import { DataTable } from '@/components/design-system/DataTable';
import { Combobox } from '@/components/design-system/Controls';
import { useFormat } from '@/lib/format';
import { useT, msg } from '@/lib/i18n';
import type { Organization } from '../../Components/types';
import '@Modules/Learning/resources/css/learning.css';

type Row = {
    id: number;
    learner: string;
    course: string;
    locale: string;
    state: string;
    completed: number;
    lessons: number;
    completionRecorded: boolean;
    endsAt: string | null;
};
type Register = {
    stats: {
        total: number;
        active: number;
        completed: number;
        expired: number;
    };
    rows: Row[];
    total: number;
    page: number;
    perPage: number;
    search: string;
    state: string;
};
const statuses: Record<string, string> = {
    all: msg('All statuses'),
    active: msg('Active'),
    suspended: msg('Suspended'),
    revoked: msg('Revoked'),
    expired: msg('Expired'),
    not_started: msg('Not started'),
};
export default function LearningRecords({
    organization,
    register,
}: {
    organization: Organization;
    register: Register;
}) {
    const { t } = useT(),
        f = useFormat();
    const base = '/work/' + organization.slug + '/learning',
        path = base + '/records';
    const go = (search: string, state: string, page: number, perPage: number) =>
        router.get(
            path,
            { search, state, page, perPage },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    return (
        <main
            className="learning-workspace learning-records op"
            data-workspace="delivery"
        >
            <Head title={t('Learner records')} />
            <Metrics
                items={[
                    [
                        t('Enrolments'),
                        f.number(register.stats.total),
                        UsersRound,
                    ],
                    [
                        t('Active enrolments'),
                        f.number(register.stats.active),
                        GraduationCap,
                    ],
                    [
                        t('Completion recorded'),
                        f.number(register.stats.completed),
                        CircleCheck,
                    ],
                    [
                        t('Expired'),
                        f.number(register.stats.expired),
                        CalendarClock,
                    ],
                ]}
            />
            <DataTable
                id="learning-records"
                rows={register.rows}
                title={t('Learner records')}
                exportCurrentPage
                tools={
                    <Combobox
                        label={t('Status')}
                        value={register.state}
                        options={Object.entries(statuses).map(
                            ([value, label]) => ({ value, label: t(label) }),
                        )}
                        onChange={(value) =>
                            go(register.search, value, 1, register.perPage)
                        }
                    />
                }
                columns={[
                    {
                        key: 'learner',
                        label: t('Learner'),
                        value: (r) => r.learner,
                        sortable: false,
                        phone: 'title',
                        render: (r) => (
                            <Link
                                className="learning-link"
                                href={base + '/completions/' + r.id}
                            >
                                {r.learner}
                            </Link>
                        ),
                    },
                    {
                        key: 'course',
                        label: t('Course'),
                        value: (r) => r.course,
                        sortable: false,
                        phone: 'meta',
                    },
                    {
                        key: 'state',
                        label: t('Status'),
                        value: (r) => t(statuses[r.state] ?? 'Pending'),
                        sortable: false,
                        phone: 'meta',
                    },
                    {
                        key: 'progress',
                        label: t('Lessons completed'),
                        value: (r) => r.completed + ' / ' + r.lessons,
                        sortable: false,
                        render: (r) => (
                            <span>
                                {r.completed} / {r.lessons}
                            </span>
                        ),
                    },
                    {
                        key: 'record',
                        label: t('Completion record'),
                        value: (r) =>
                            r.completionRecorded
                                ? t('Recorded')
                                : t('Not recorded'),
                        sortable: false,
                        render: (r) => (
                            <Link
                                className="learning-link"
                                href={base + '/completions/' + r.id}
                            >
                                {r.completionRecorded
                                    ? t('Recorded')
                                    : t('Not recorded')}
                            </Link>
                        ),
                    },
                    {
                        key: 'end',
                        label: t('Access ends'),
                        value: (r) => (r.endsAt ? f.date(r.endsAt) : null),
                        sortable: false,
                    },
                    {
                        key: 'transcript',
                        label: t('Learning transcript'),
                        value: () => null,
                        sortable: false,
                        render: (r) => (
                            <Link
                                className="learning-link"
                                href={
                                    base +
                                    '/completions/' +
                                    r.id +
                                    '/transcript'
                                }
                            >
                                <FileText size={14} />
                                {t('Learning transcript')}
                            </Link>
                        ),
                    },
                ]}
                serverState={{
                    total: register.total,
                    page: register.page,
                    perPage: register.perPage,
                    search: register.search,
                }}
                pageSizes={[10, 20, 50]}
                maxPageSize={50}
                onQueryChange={(q) =>
                    go(q.search, register.state, q.page, q.perPage)
                }
                empty={t('No learner records')}
            />
        </main>
    );
}
