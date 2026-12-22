import { CalendarPlus, Lock, LockOpen } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { useMoney, useSend } from './books';
import type { FinanceShared } from './types';

type Period = {
    id: number;
    starts: string;
    ends: string;
    status: string;
    accountingYear: { start: string; end: string } | null;
    closedBy: number | null;
    closedAt: string | null;
    entries: number;
    posted: string;
    drafts: number;
};
type Event = {
    id: number;
    periodId: number;
    starts: string;
    ends: string;
    action: string;
    actorId: number | null;
    reason: string | null;
    at: string;
};
type Props = {
    shared: FinanceShared;
    base: string;
    data: { periods: Period[]; history: Event[]; today: string };
};

export function PeriodsSection({ shared, base, data }: Props) {
    const f = useFormat();
    const { t } = useT();
    const money = useMoney(shared.entity.currency);
    const { send, busy, error, setError } = useSend(base, shared.entity.id);
    const [active, setActive] = useState<number | null>(null);
    const [reopening, setReopening] = useState<number | null>(null);
    const [reason, setReason] = useState('');
    const grouped = new Map<string, Period[]>();
    for (const period of data.periods) {
        const key = period.accountingYear?.start ?? '';
        const list = grouped.get(key) ?? [];
        list.push(period);
        grouped.set(key, list);
    }
    const years = [...grouped.entries()].sort(([a], [b]) => b.localeCompare(a));
    const who = (id: number | null) =>
        id === null
            ? 'the system'
            : id === shared.meId
              ? 'you'
              : 'a team member';
    const run = (id: number, fn: () => void) => {
        setActive(id);
        setError('');
        fn();
    };

    return (
        <div className="fw-page">
            <Panel
                title="Fiscal periods"
                description="Each month is open until you close it. A closed month cannot take new entries, so reports for it stay the same."
                actions={
                    shared.canManage && (
                        <Button
                            loading={busy && active === null}
                            onClick={() => {
                                setActive(null);
                                send('post', '/periods/next-year', {});
                            }}
                        >
                            <CalendarPlus size={14} aria-hidden="true" /> Create
                            next fiscal year
                        </Button>
                    )
                }
            >
                {active === null && error && (
                    <p className="fw-error" role="alert">
                        {error}
                    </p>
                )}
                {years.map(([id, periods]) => (
                    <div className="fw-year" key={id}>
                        <h3>
                            {periods[0]?.accountingYear
                                ? t('Fiscal year :from to :to', {
                                      from: f.date(
                                          periods[0].accountingYear.start,
                                      ),
                                      to: f.date(periods[0].accountingYear.end),
                                  })
                                : t(
                                      'Periods without a recorded accounting year',
                                  )}
                        </h3>
                        {periods
                            .slice()
                            .sort((a, b) => a.starts.localeCompare(b.starts))
                            .map((p) => (
                                <div key={p.id}>
                                    <div
                                        className="fw-month"
                                        data-state={p.status}
                                    >
                                        <strong>{f.monthYear(p.starts)}</strong>
                                        <span>
                                            {p.entries}{' '}
                                            {p.entries === 1
                                                ? 'entry'
                                                : 'entries'}{' '}
                                            · {money(p.posted)}
                                        </span>
                                        <span>
                                            {p.drafts > 0 ? (
                                                <span
                                                    className="fw-chip"
                                                    data-tone="warn"
                                                >
                                                    {p.drafts}{' '}
                                                    {p.drafts === 1
                                                        ? 'draft'
                                                        : 'drafts'}
                                                </span>
                                            ) : null}{' '}
                                            <span
                                                className="fw-chip"
                                                data-tone={
                                                    p.status === 'open'
                                                        ? 'good'
                                                        : undefined
                                                }
                                            >
                                                {p.status === 'open'
                                                    ? 'Open'
                                                    : 'Closed'}
                                            </span>
                                        </span>
                                        {shared.canManage &&
                                            (p.status === 'open' ? (
                                                <Button
                                                    size="sm"
                                                    loading={
                                                        busy && active === p.id
                                                    }
                                                    onClick={() =>
                                                        run(p.id, () =>
                                                            send(
                                                                'post',
                                                                '/periods/' +
                                                                    p.id +
                                                                    '/close',
                                                                {},
                                                            ),
                                                        )
                                                    }
                                                >
                                                    <Lock
                                                        size={13}
                                                        aria-hidden="true"
                                                    />{' '}
                                                    Close month
                                                </Button>
                                            ) : (
                                                <Button
                                                    size="sm"
                                                    onClick={() => {
                                                        setReopening(p.id);
                                                        setReason('');
                                                        setError('');
                                                    }}
                                                >
                                                    <LockOpen
                                                        size={13}
                                                        aria-hidden="true"
                                                    />{' '}
                                                    Reopen
                                                </Button>
                                            ))}
                                    </div>
                                    {active === p.id && error && (
                                        <p className="fw-error" role="alert">
                                            {error}
                                        </p>
                                    )}
                                    {reopening === p.id && (
                                        <div className="fw-actions">
                                            <input
                                                className="fw-input"
                                                aria-label="Reason for reopening"
                                                placeholder="Why is this month being reopened?"
                                                value={reason}
                                                onChange={(e) =>
                                                    setReason(e.target.value)
                                                }
                                                maxLength={500}
                                            />
                                            <Button
                                                variant="primary"
                                                disabled={
                                                    reason.trim().length < 5
                                                }
                                                loading={
                                                    busy && active === p.id
                                                }
                                                onClick={() =>
                                                    run(p.id, () =>
                                                        send(
                                                            'post',
                                                            '/periods/' +
                                                                p.id +
                                                                '/reopen',
                                                            { reason },
                                                            () =>
                                                                setReopening(
                                                                    null,
                                                                ),
                                                        ),
                                                    )
                                                }
                                            >
                                                Reopen month
                                            </Button>
                                            <Button
                                                onClick={() =>
                                                    setReopening(null)
                                                }
                                            >
                                                Cancel
                                            </Button>
                                        </div>
                                    )}
                                </div>
                            ))}
                    </div>
                ))}
                {data.periods.length === 0 && (
                    <p className="fw-empty">
                        No periods yet. Create the fiscal year to start posting.
                    </p>
                )}
            </Panel>
            <Panel
                title="History"
                description="Who closed or reopened a month, and why."
            >
                {data.history.length === 0 ? (
                    <p className="fw-empty">
                        Nothing has been closed or reopened yet.
                    </p>
                ) : (
                    <ul className="fw-list">
                        {data.history.map((e) => (
                            <li key={e.id}>
                                <div>
                                    <strong>
                                        {f.monthYear(e.starts)} {e.action}
                                    </strong>
                                    <small>
                                        By {who(e.actorId)}
                                        {e.reason ? ' · ' + e.reason : ''}
                                    </small>
                                </div>
                                <small>{f.dateTime(e.at)}</small>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
        </div>
    );
}
