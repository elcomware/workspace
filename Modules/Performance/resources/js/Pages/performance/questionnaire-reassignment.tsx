import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { UsersRound } from 'lucide-react';
import './questionnaire-workbench.css';

type Seat = {
    assignment_id: number;
    cycle_id: number;
    version_id: number;
    role: string;
    reviewer: string;
    subject: string;
    can_reassign: boolean;
    submitted: boolean;
};
type Detail = Seat & {
    revision: number;
    candidates: { id: number; name: string }[];
    more_candidates: boolean;
    history: {
        id: number;
        from_name: string;
        to_name: string;
        changed_at: string;
        reason: string;
    }[];
};
type Props = {
    organization: { slug: string };
    cycle: number;
    seats: { items: Seat[]; next: number | null } | null;
    seat: Detail | null;
    find: string;
};

function Replacement({
    seat,
    path,
    find,
}: {
    seat: Detail;
    path: string;
    find: string;
}) {
    const { t } = useT();
    const search = useForm({ find });
    const form = useForm({
        employee_id: '',
        reason: '',
        revision: seat.revision,
        version_id: seat.version_id,
    });
    return (
        <Panel title={t('Replace reviewer')}>
            <form
                className="qw-form qw-stack"
                onSubmit={(e) => {
                    e.preventDefault();
                    search.get(path, { preserveState: false });
                }}
            >
                <label>
                    {t('Find an eligible reviewer')}
                    <input
                        value={search.data.find}
                        maxLength={100}
                        onChange={(event) =>
                            search.setData('find', event.target.value)
                        }
                    />
                </label>
                <Button type="submit" disabled={search.processing}>
                    {t('Search')}
                </Button>
            </form>
            {seat.candidates.length ? (
                <form
                    className="qw-form qw-stack qw-question"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(path);
                    }}
                >
                    <div>
                        <Combobox
                            label={t('Replacement reviewer')}
                            placeholder={t('Choose a reviewer')}
                            required
                            value={form.data.employee_id}
                            options={seat.candidates.map((person) => ({
                                value: person.id,
                                label: person.name,
                            }))}
                            onChange={(value) =>
                                form.setData('employee_id', value)
                            }
                        />
                    </div>
                    {seat.more_candidates && (
                        <p>{t('Search to find more eligible reviewers.')}</p>
                    )}
                    <label>
                        {t('Reason for replacing the reviewer')}
                        <textarea
                            required
                            rows={3}
                            maxLength={500}
                            value={form.data.reason}
                            onChange={(event) =>
                                form.setData('reason', event.target.value)
                            }
                        />
                    </label>
                    {Object.entries(form.errors).map(([key, message]) => (
                        <p role="alert" key={key}>
                            {message}
                        </p>
                    ))}
                    <Button
                        type="submit"
                        variant="primary"
                        disabled={
                            form.processing ||
                            !form.data.employee_id ||
                            !form.data.reason.trim()
                        }
                    >
                        {t('Confirm reviewer replacement')}
                    </Button>
                </form>
            ) : (
                <p>{t('No eligible replacement reviewers found.')}</p>
            )}
        </Panel>
    );
}

export default function QuestionnaireReassignment({
    organization,
    cycle,
    seats,
    seat,
    find,
}: Props) {
    const { t } = useT();
    const formatter = useFormat();
    const manage =
        '/work/' + organization.slug + '/performance/questionnaires/manage';
    const base = manage + '/assignments';
    const scoped = base + '?cycle=' + cycle;
    const path = (assignment: number) => base + '/' + assignment + '/reassign';
    const role = (value: string) =>
        t(value === 'self' ? 'Self' : value === 'manager' ? 'Manager' : 'Peer');
    return (
        <div className="qw-stack" data-workspace="people">
            <Head title={t('Questionnaire assignments')} />
            <header className="qw-head">
                <span className="v-icon-tile">
                    <UsersRound size={22} aria-hidden="true" />
                </span>
                <h1>{t('Questionnaire assignments')}</h1>
                <HelpTip label={t('Replacing reviewers')}>
                    {t(
                        'Only open, unsubmitted assignments can be reassigned. The former reviewer loses access and the change is recorded.',
                    )}
                </HelpTip>
            </header>
            <Link
                className="qw-link"
                href={seat ? scoped : manage + '?cycle=' + cycle}
            >
                {t(seat ? 'Back to assignments' : 'Questionnaire cycles')}
            </Link>
            {seats && (
                <Panel title={t('Reviewers in this cycle')}>
                    {seats.items.length === 0 ? (
                        <p>
                            {t('No questionnaire assignments in this cycle.')}
                        </p>
                    ) : (
                        <ul className="qw-rows">
                            {seats.items.map((row) => (
                                <li key={row.assignment_id}>
                                    <div>
                                        <strong>{row.subject}</strong>
                                        <div>
                                            {role(row.role)} · {row.reviewer}
                                        </div>
                                    </div>
                                    <div>
                                        {row.submitted
                                            ? t('Submitted')
                                            : t('Pending')}{' '}
                                        ·{' '}
                                        <Link href={path(row.assignment_id)}>
                                            {t(
                                                row.can_reassign
                                                    ? 'Review assignment'
                                                    : 'View assignment',
                                            )}
                                        </Link>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                    {seats.next && (
                        <Link
                            className="qw-link"
                            href={scoped + '&after=' + seats.next}
                        >
                            {t('Next page')}
                        </Link>
                    )}
                </Panel>
            )}
            {seat && (
                <>
                    <Panel
                        title={seat.subject}
                        description={role(seat.role) + ' · ' + seat.reviewer}
                    >
                        <p>{t(seat.submitted ? 'Submitted' : 'Pending')}</p>
                        {!seat.can_reassign && (
                            <p>{t('This assignment cannot be reassigned.')}</p>
                        )}
                    </Panel>
                    {seat.can_reassign && (
                        <Replacement
                            key={
                                seat.assignment_id +
                                ':' +
                                seat.revision +
                                ':' +
                                find
                            }
                            seat={seat}
                            path={path(seat.assignment_id)}
                            find={find}
                        />
                    )}
                    {seat.history.length > 0 && (
                        <Panel title={t('Recent reviewer changes')}>
                            <ul className="qw-rows">
                                {seat.history.map((change) => (
                                    <li key={change.id}>
                                        <div>
                                            <strong>
                                                {t(
                                                    ':previous replaced by :next',
                                                    {
                                                        previous:
                                                            change.from_name,
                                                        next: change.to_name,
                                                    },
                                                )}
                                            </strong>
                                            <div>{change.reason}</div>
                                        </div>
                                        <time dateTime={change.changed_at}>
                                            {formatter.dateTime(
                                                change.changed_at,
                                            )}
                                        </time>
                                    </li>
                                ))}
                            </ul>
                        </Panel>
                    )}
                </>
            )}
        </div>
    );
}
