import { Link } from '@inertiajs/react';
import { Pencil, RotateCcw, Trash2, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { financeUrl, useSend } from './books';
import { STATE_LABEL, journalName } from './types';
import type { EntryDetail, FinanceShared } from './types';

type Props = {
    entry: EntryDetail;
    shared: FinanceShared;
    base: string;
    close: () => void;
    edit: () => void;
    open: (id: number) => void;
};

/** One entry: its lines, where it came from, what happened to it, and what can be done next. */
export function EntryPanel({ entry, shared, base, close, edit, open }: Props) {
    const f = useFormat();
    const money = (value: string) => f.decimal(value);
    const { send, busy, error } = useSend(base, shared.entity.id);
    const [reversing, setReversing] = useState(false);
    const [date, setDate] = useState(shared.today);
    const [discarding, setDiscarding] = useState(false);
    const link = (section: string) =>
        financeUrl(base, shared.entity.id, section);

    return (
        <Panel
            title={entry.isDraft ? 'Draft entry' : entry.reference}
            description={`${f.date(entry.date)} · ${journalName(entry.journal)} · ${STATE_LABEL[entry.state] ?? entry.state} · ${entry.currency}`}
            actions={
                <Button variant="icon" aria-label="Close entry" onClick={close}>
                    <X size={16} />
                </Button>
            }
        >
            <div className="fw-detail">
                <h3>{entry.description}</h3>
                {entry.reversalOf && (
                    <p className="fw-notice">
                        This entry reverses{' '}
                        <button
                            type="button"
                            className="fw-link"
                            onClick={() => open(entry.reversalOf!.id)}
                        >
                            {entry.reversalOf.reference}
                        </button>
                        .
                    </p>
                )}
                {entry.reversedBy && (
                    <p className="fw-notice" data-tone="warn">
                        Reversed by{' '}
                        <button
                            type="button"
                            className="fw-link"
                            onClick={() => open(entry.reversedBy!.id)}
                        >
                            {entry.reversedBy.reference}
                        </button>
                        .
                    </p>
                )}
                <div className="fw-scroll">
                    <table className="fw-table">
                        <thead>
                            <tr>
                                <th>Account</th>
                                <th className="fw-num">Debit</th>
                                <th className="fw-num">Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            {entry.lines.map((l) => (
                                <tr key={l.id}>
                                    <td>
                                        <Link
                                            href={financeUrl(
                                                base,
                                                shared.entity.id,
                                                'ledger',
                                                { account: l.accountId },
                                            )}
                                        >
                                            {l.account}
                                        </Link>
                                        {l.memo && (
                                            <div className="fw-empty">
                                                {l.memo}
                                            </div>
                                        )}
                                    </td>
                                    <td className="fw-num">
                                        {Number(l.debit) ? money(l.debit) : ''}
                                    </td>
                                    <td className="fw-num">
                                        {Number(l.credit)
                                            ? money(l.credit)
                                            : ''}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total</td>
                                <td className="fw-num">
                                    {money(entry.debits)}
                                </td>
                                <td className="fw-num">
                                    {money(entry.credits)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                {entry.sources.length > 0 && (
                    <div>
                        <strong>Came from</strong>
                        <ul className="fw-list">
                            {entry.sources.map((s) => (
                                <li key={s.kind + s.reference}>
                                    <span>
                                        {s.label} {s.reference}
                                    </span>
                                    <Link href={link(s.section)}>Open</Link>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
                <div>
                    <strong>What happened</strong>
                    <ul className="fw-list">
                        {entry.activity.map((a, i) => (
                            <li key={i}>
                                <span>{a.text}</span>
                                <small>{f.dateTime(a.at)}</small>
                            </li>
                        ))}
                    </ul>
                </div>
                {error && (
                    <p className="fw-error" role="alert">
                        {error}
                    </p>
                )}
                {shared.canManage && entry.isDraft && (
                    <div className="fw-actions">
                        <Button variant="primary" onClick={edit}>
                            <Pencil size={14} aria-hidden="true" /> Edit and
                            post
                        </Button>
                        {discarding ? (
                            <>
                                <span>Discard this draft?</span>
                                <Button
                                    variant="danger"
                                    loading={busy}
                                    onClick={() =>
                                        send(
                                            'post',
                                            '/entries/' + entry.id + '/discard',
                                            {},
                                            close,
                                        )
                                    }
                                >
                                    Yes, discard
                                </Button>
                                <Button onClick={() => setDiscarding(false)}>
                                    Keep it
                                </Button>
                            </>
                        ) : (
                            <Button onClick={() => setDiscarding(true)}>
                                <Trash2 size={14} aria-hidden="true" /> Discard
                                draft
                            </Button>
                        )}
                    </div>
                )}
                {shared.canManage && entry.canReverse && (
                    <div className="fw-actions">
                        {reversing ? (
                            <>
                                <p className="fw-notice">
                                    A reversal posts a new entry with debits and
                                    credits swapped. The original stays in the
                                    books.
                                </p>
                                <DateField
                                    label="Reversal date"
                                    value={date}
                                    onChange={setDate}
                                />
                                <Button
                                    variant="danger"
                                    loading={busy}
                                    onClick={() =>
                                        send(
                                            'post',
                                            '/entries/' + entry.id + '/reverse',
                                            { date },
                                        )
                                    }
                                >
                                    Reverse entry
                                </Button>
                                <Button onClick={() => setReversing(false)}>
                                    Cancel
                                </Button>
                            </>
                        ) : (
                            <Button onClick={() => setReversing(true)}>
                                <RotateCcw size={14} aria-hidden="true" />{' '}
                                Reverse entry
                            </Button>
                        )}
                    </div>
                )}
                {!entry.periodOpen && entry.state === 'posted' && (
                    <p className="fw-notice" data-tone="warn">
                        This entry is in a closed period. Reopen the period
                        before reversing it.
                    </p>
                )}
            </div>
        </Panel>
    );
}
