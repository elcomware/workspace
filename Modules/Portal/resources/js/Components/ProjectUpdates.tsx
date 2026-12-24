import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import './project-gates.css';
import { useForm } from '@inertiajs/react';
import { date } from './ClientShell';

export type Item = {
    status: string;
    title: string;
    format: string;
    criteria: string;
    description: string;
    due: string;
};
export type Gate = {
    id: number;
    revision: number;
    starts: string;
    ends: string;
    name: string;
    approval: boolean;
    decision: string | null;
    conditions: string | null;
    response: string | null;
    comment: string | null;
    responded_at: string | null;
    items: Item[];
};
export type Updates = {
    phases: Gate[][];
    milestones?: {
        id: number;
        name: string;
        due_on: string;
        done_at: string | null;
    }[];
    records: {
        id: number;
        revision: number;
        kind: string;
        title: string;
        summary: string;
        status: string;
    }[];
};
export function UpdateResponse({
    url,
    revision,
}: {
    url: string;
    revision: number;
}) {
    const { t } = useT();
    const form = useForm({ comment: '', revision, decision: '' });
    function submit(decision: string) {
        form.transform((data) => ({ ...data, decision }));
        form.post(url, {
            preserveScroll: true,
        });
    }
    return (
        <div className="cp-stack">
            <label>
                {t('Review comment')}
                <textarea
                    rows={2}
                    value={form.data.comment}
                    onChange={(e) => form.setData('comment', e.target.value)}
                    placeholder={t('Required for a change request')}
                />
            </label>
            {Object.values(form.errors).map((message) => (
                <p role="alert" key={message}>
                    {message}
                </p>
            ))}
            <div className="cp-actions">
                <Button
                    variant="primary"
                    disabled={form.processing}
                    onClick={() => submit('approved')}
                >
                    {t('Approve')}
                </Button>
                <Button
                    disabled={form.processing}
                    onClick={() => submit('changes_requested')}
                >
                    {t('Request changes')}
                </Button>
            </div>
        </div>
    );
}
export function GateScope({ gate: g }: { gate: Gate }) {
    const { t } = useT();
    const formatter = useFormat();
    return (
        <div className="cp-gate-scope">
            {g.items.map((item, i) => (
                <article key={i}>
                    <div className="cp-split">
                        <strong>
                            {i + 1}. {item.title}
                        </strong>
                        <StatusChip value={t(item.status || 'Planned')} />
                    </div>
                    <small>
                        {item.format} ·{' '}
                        {t('Due :date', { date: date(formatter, item.due) })}
                    </small>
                    {item.description && <p>{item.description}</p>}
                    {item.criteria && (
                        <p>
                            <b>{t('Acceptance criteria')}</b> · {item.criteria}
                        </p>
                    )}
                </article>
            ))}
            {!g.items.length && (
                <p>{t('No deliverables shared for this phase.')}</p>
            )}
        </div>
    );
}

export function GateReview({ gate: g }: { gate: Gate }) {
    const { t } = useT();
    const formatter = useFormat();
    return (
        <>
            <div className="cp-split">
                <strong>{t('Client agreement')}</strong>
                <StatusChip
                    value={t(
                        g.response ||
                            (g.approval
                                ? 'Awaiting client'
                                : 'For information'),
                    )}
                />
            </div>
            {g.responded_at && <p>{date(formatter, g.responded_at, true)}</p>}
            {g.comment && <p>{g.comment}</p>}
            {g.decision && (
                <div className="cp-split">
                    <strong>{t('Gate decision')}</strong>
                    <StatusChip value={t(g.decision)} />
                </div>
            )}
            {g.conditions && <p>{g.conditions}</p>}
        </>
    );
}
