import { useT } from '@/lib/i18n';
import { Plus, Trash2, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useSend, useMoney } from './books';
import { JOURNALS } from './types';
import type {
    AccountChoice,
    EntryDetail,
    FinanceShared,
    Project,
} from './types';

type Line = {
    key: number;
    account: string;
    memo: string;
    debit: string;
    credit: string;
};

const SCALE = 10000n;

/** Exact amount in ten-thousandths, or null when the text is not a plain decimal. */
export function units(text: string): bigint | null {
    const t = text.trim().replace(/\s/g, '');
    if (t === '') return 0n;
    if (!/^\d{1,16}(\.\d{1,4})?$/.test(t)) return null;
    const [whole, frac = ''] = t.split('.');

    return BigInt(whole) * SCALE + BigInt(frac.padEnd(4, '0'));
}

const text = (n: bigint) => {
    const abs = n < 0n ? -n : n;

    return (
        String(abs / SCALE) +
        (abs % SCALE === 0n
            ? ''
            : '.' +
              String(abs % SCALE)
                  .padStart(4, '0')
                  .replace(/0+$/, ''))
    );
};

let counter = 1;
const blank = (): Line => ({
    key: counter++,
    account: '',
    memo: '',
    debit: '',
    credit: '',
});

type Props = {
    shared: FinanceShared;
    base: string;
    choices: AccountChoice[];
    roles: Record<string, number>;
    templates: [string, string, string, string][];
    projects: Project[];
    draft: EntryDetail | null;
    close: () => void;
};

export function EntryDialog({
    shared,
    base,
    choices,
    roles,
    templates,
    draft,
    close,
}: Props) {
    const { t } = useT();
    const title = draft ? t('Edit draft entry') : t('New journal entry');
    const money = useMoney(shared.entity.currency);
    const ref = useRef<HTMLDialogElement>(null);
    const { send, busy, error, setError } = useSend(base, shared.entity.id);
    const [date, setDate] = useState(draft?.date ?? shared.today);
    const [journal, setJournal] = useState(draft?.journal ?? 'OD');
    const [description, setDescription] = useState(draft?.description ?? '');
    const [lines, setLines] = useState<Line[]>(
        draft
            ? draft.lines.map((l) => ({
                  key: counter++,
                  account: String(l.accountId),
                  memo: l.memo ?? '',
                  debit: Number(l.debit) ? text(units(l.debit) ?? 0n) : '',
                  credit: Number(l.credit) ? text(units(l.credit) ?? 0n) : '',
              }))
            : [blank(), blank()],
    );

    useEffect(() => {
        const modal = ref.current!;
        modal.showModal();

        return () => modal.close();
    }, []);

    const parsed = lines.map((l) => ({
        d: units(l.debit),
        c: units(l.credit),
    }));
    const invalid = parsed.some((p) => p.d === null || p.c === null);
    const debits = parsed.reduce((s, p) => s + (p.d ?? 0n), 0n);
    const credits = parsed.reduce((s, p) => s + (p.c ?? 0n), 0n);
    const diff = debits - credits;
    const filled = lines.filter(
        (l, i) =>
            l.account !== '' ||
            (parsed[i].d ?? 0n) > 0n ||
            (parsed[i].c ?? 0n) > 0n,
    );
    const complete =
        filled.length >= 2 &&
        filled.every((l) => {
            const p = parsed[lines.indexOf(l)];

            return l.account !== '' && (p.d ?? 0n) > 0n !== (p.c ?? 0n) > 0n;
        });
    const balanced = !invalid && complete && diff === 0n && debits > 0n;
    const options = choices.map((c) => ({
        value: String(c.value),
        label: c.label,
    }));

    function setLine(key: number, patch: Partial<Line>) {
        setLines((all) =>
            all.map((l) => (l.key === key ? { ...l, ...patch } : l)),
        );
    }

    function template(label: string) {
        const found = templates.find((t) => t[0] === label);
        if (!found) return;
        const debit = roles[found[1]];
        const credit = roles[found[2]];
        setDescription(label);
        setLines([
            { ...blank(), account: debit ? String(debit) : '' },
            { ...blank(), account: credit ? String(credit) : '' },
        ]);
    }

    function submit(mode: 'post' | 'draft') {
        setError('');
        const body = {
            date,
            journal,
            description,
            mode,
            lines: filled.map((l) => ({
                account_id: Number(l.account),
                memo: l.memo || null,
                debit: l.debit.trim() || '0',
                credit: l.credit.trim() || '0',
            })),
        };
        send(
            draft ? 'put' : 'post',
            draft ? '/entries/' + draft.id : '/entries',
            body,
            close,
        );
    }

    return (
        <dialog
            ref={ref}
            aria-label={title}
            className="fw-dialog"
            onCancel={(e) => {
                e.preventDefault();
                if (!busy) close();
            }}
        >
            <form
                className="fw-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (balanced && !busy) submit('post');
                }}
            >
                <header>
                    <h2>{title}</h2>
                    <button
                        type="button"
                        aria-label={t('Close')}
                        disabled={busy}
                        onClick={close}
                    >
                        <X size={20} />
                    </button>
                </header>
                {!draft && templates.length > 0 && (
                    <div className="fw-field">
                        <span>
                            {t('Start from a common entry')}{' '}
                            <HelpTip label={t('Common entries')}>
                                {t(
                                    'Fills the two accounts for you. You can still change every line.',
                                )}
                            </HelpTip>
                        </span>
                        <Combobox
                            label={t('Common entries')}
                            placeholder={t('Choose a common entry')}
                            options={templates.map((t) => t[0])}
                            value=""
                            onChange={template}
                        />
                    </div>
                )}
                <div
                    className="fw-line"
                    style={{
                        gridTemplateColumns:
                            'minmax(0,1fr) minmax(0,1fr) minmax(0,1fr)',
                    }}
                >
                    <div className="fw-field">
                        <span>{t('Date')}</span>
                        <DateField
                            label={t('Entry date')}
                            value={date}
                            onChange={setDate}
                        />
                    </div>
                    <div className="fw-field">
                        <span>{t('Journal')}</span>
                        <Combobox
                            label={t('Journal')}
                            options={JOURNALS.map(({ value, label }) => ({
                                value,
                                label: t(label),
                            }))}
                            value={journal}
                            onChange={setJournal}
                        />
                    </div>
                    <div className="fw-field">
                        <span>{t('Number')}</span>
                        <small>
                            {draft && !draft.isDraft
                                ? draft.reference
                                : t('Assigned when posted')}
                        </small>
                    </div>
                </div>
                <label className="fw-field">
                    <span>{t('Description')}</span>
                    <input
                        value={description}
                        onChange={(e) => setDescription(e.target.value)}
                        maxLength={500}
                        placeholder={t('What happened, in a few words')}
                    />
                </label>
                <div className="fw-lines">
                    <div className="fw-line fw-line-head">
                        <span>{t('Account')}</span>
                        <span>{t('Note')}</span>
                        <span>{t('Debit')}</span>
                        <span>{t('Credit')}</span>
                        <span />
                    </div>
                    {lines.map((l, i) => (
                        <div className="fw-line" key={l.key}>
                            <Combobox
                                label={t('Account, line :line', {
                                    line: i + 1,
                                })}
                                placeholder={t('Choose an account')}
                                options={options}
                                value={l.account}
                                onChange={(v) => setLine(l.key, { account: v })}
                            />
                            <input
                                className="fw-input"
                                aria-label={t('Note, line :line', {
                                    line: i + 1,
                                })}
                                value={l.memo}
                                onChange={(e) =>
                                    setLine(l.key, { memo: e.target.value })
                                }
                                placeholder={t('Optional')}
                            />
                            <input
                                className="fw-input fw-num"
                                inputMode="decimal"
                                aria-label={t('Debit, line :line', {
                                    line: i + 1,
                                })}
                                value={l.debit}
                                onChange={(e) =>
                                    setLine(l.key, {
                                        debit: e.target.value,
                                        credit: e.target.value ? '' : l.credit,
                                    })
                                }
                            />
                            <input
                                className="fw-input fw-num"
                                inputMode="decimal"
                                aria-label={t('Credit, line :line', {
                                    line: i + 1,
                                })}
                                value={l.credit}
                                onChange={(e) =>
                                    setLine(l.key, {
                                        credit: e.target.value,
                                        debit: e.target.value ? '' : l.debit,
                                    })
                                }
                            />
                            <Button
                                variant="icon"
                                aria-label={t('Remove line :line', {
                                    line: i + 1,
                                })}
                                disabled={lines.length <= 2}
                                onClick={() =>
                                    setLines((all) =>
                                        all.filter((x) => x.key !== l.key),
                                    )
                                }
                            >
                                <Trash2 size={15} />
                            </Button>
                        </div>
                    ))}
                    <div>
                        <Button
                            size="sm"
                            onClick={() => setLines((all) => [...all, blank()])}
                        >
                            <Plus size={14} aria-hidden="true" />{' '}
                            {t('Add a line')}
                        </Button>
                    </div>
                </div>
                <div
                    className="fw-balance"
                    data-ok={balanced}
                    aria-live="polite"
                >
                    <span>
                        {t('Debits')}
                        <b>{money(text(debits))}</b>
                    </span>
                    <span>
                        {t('Credits')}
                        <b>{money(text(credits))}</b>
                    </span>
                    <span>
                        {t('Difference')}
                        <b>{money(text(diff))}</b>
                    </span>
                </div>
                {invalid && (
                    <p className="fw-error">
                        {t(
                            'Amounts must be plain numbers, for example 25000 or 1500.5.',
                        )}
                    </p>
                )}
                {error && (
                    <p className="fw-error" role="alert">
                        {error}
                    </p>
                )}
                <footer>
                    <Button onClick={close} disabled={busy}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        disabled={
                            busy ||
                            invalid ||
                            filled.length === 0 ||
                            description.trim() === ''
                        }
                        onClick={() => submit('draft')}
                    >
                        {t('Save as draft')}
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        disabled={
                            !balanced || busy || description.trim() === ''
                        }
                        loading={busy}
                    >
                        {t('Post entry')}
                    </Button>
                </footer>
            </form>
        </dialog>
    );
}
