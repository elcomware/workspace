import { router } from '@inertiajs/react';
import { Download, FileCheck, Upload } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/bank-statement-import.css';

export type ImportBank = {
    id: number;
    name: string;
    currency: string;
    maskedNumber: string | null;
};

type PreviewRow = {
    row: number;
    booked_on: string;
    reference: string;
    amount: string;
    currency: string;
    status: 'new' | 'duplicate' | 'conflict';
};
type Preview = {
    bank: Pick<ImportBank, 'id' | 'name' | 'currency'>;
    rows: PreviewRow[];
    counts: {
        total: number;
        new: number;
        duplicates: number;
        conflicts: number;
    };
    receipt: string | null;
    expiresAt: string | null;
};
type ImportResult = {
    bank: Preview['bank'];
    counts: {
        total: number;
        inserted: number;
        duplicates: number;
        conflicts: number;
    };
};
type Review = {
    preview: Preview;
    file: File;
    bankId: number;
};

const MAX_SIZE = 1_048_576;
const template =
    'data:text/csv;charset=utf-8,' +
    encodeURIComponent('booked_on,reference,amount,currency\r\n');
const priority = { conflict: 0, new: 1, duplicate: 2 } as const;

function requestHeaders() {
    const cookie = document.cookie
        .split('; ')
        .find((item) => item.startsWith('XSRF-TOKEN='));
    return {
        Accept: 'application/json',
        'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
    };
}

export function BankStatementImport({
    base,
    entity,
    banks,
    close,
}: {
    base: string;
    entity: { id: number; name: string };
    banks: ImportBank[];
    close: () => void;
}) {
    const f = useFormat();
    const { t, tc } = useT();
    const title = useId();
    const guidance = useId();
    const csvInput = useId();
    const csvName = useId();
    const titleRef = useRef<HTMLSpanElement>(null);
    const resultRef = useRef<HTMLHeadingElement>(null);
    const errorsRef = useRef<HTMLUListElement>(null);
    const active = useRef<AbortController | null>(null);
    const [bankId, setBankId] = useState(
        banks.length === 1 ? banks[0].id : null,
    );
    const [file, setFile] = useState<File | null>(null);
    const [stage, setStage] = useState<'preview' | 'commit' | null>(null);
    const [review, setReview] = useState<Review | null>(null);
    const [completed, setCompleted] = useState<ImportResult | null>(null);
    const [errors, setErrors] = useState<string[]>([]);
    const bank = banks.find((item) => item.id === bankId);

    useEffect(() => {
        titleRef.current?.focus();
        return () => active.current?.abort();
    }, []);
    useEffect(() => {
        if (review || completed) resultRef.current?.focus();
    }, [review, completed]);
    useEffect(() => {
        if (errors.length > 0) errorsRef.current?.focus();
    }, [errors]);

    const labels = {
        new: t('Ready to import'),
        duplicate: t('Already imported'),
        conflict: t('Reference conflict'),
    };
    const displayBank = (value: Pick<ImportBank, 'name' | 'currency'>) =>
        value.name + ' · ' + value.currency;
    const validateFile = (value: File) =>
        value.size > MAX_SIZE
            ? t('Choose a CSV file no larger than 1 MB.')
            : value.size === 0
              ? t('The CSV file is empty.')
              : null;
    const selectFile = (value: File | null) => {
        setFile(value);
        setReview(null);
        const issue = value ? validateFile(value) : null;
        setErrors(issue ? [issue] : []);
    };
    const selectBank = (value: string) => {
        setBankId(value ? Number(value) : null);
        setReview(null);
        setErrors([]);
    };
    const request = async (
        action: 'preview' | 'commit',
        selection: {
            file: File;
            bankId: number;
            receipt?: string;
        },
    ) => {
        if (active.current) return;
        const stop = new AbortController();
        active.current = stop;
        setStage(action);
        setErrors([]);
        if (action === 'preview') setReview(null);
        const data = new FormData();
        data.append('entity', String(entity.id));
        data.append('bank_id', String(selection.bankId));
        data.append('file', selection.file);
        if (action === 'commit' && selection.receipt) {
            data.append('receipt', selection.receipt);
            data.append('confirmed', '1');
        }
        try {
            const response = await fetch(base + '/bank-statements/' + action, {
                method: 'POST',
                headers: requestHeaders(),
                body: data,
                signal: stop.signal,
                cache: 'no-store',
                credentials: 'same-origin',
            });
            if (stop.signal.aborted) return;
            if (!response.ok) {
                if (action === 'commit') setReview(null);
                if (response.status === 409) {
                    setErrors([
                        t(
                            'Bank transactions changed. Preview the file again before importing.',
                        ),
                    ]);
                    return;
                }
                if (response.status === 422) {
                    const payload = (await response.json()) as {
                        errors?: {
                            file?: string[];
                            receipt?: string[];
                            bank_id?: string[];
                        };
                    };
                    if (stop.signal.aborted) return;
                    const messages =
                        payload.errors?.file ?? payload.errors?.bank_id;
                    setErrors(
                        payload.errors?.receipt
                            ? [
                                  t(
                                      'This preview expired or no longer matches. Preview the same file again.',
                                  ),
                              ]
                            : messages?.length
                              ? messages
                              : [
                                    t(
                                        'Check the selected bank account and CSV file.',
                                    ),
                                ],
                    );
                    return;
                }
                setErrors([
                    response.status === 419
                        ? t(
                              'Your session expired. Reload before previewing the file again.',
                          )
                        : [401, 403, 404].includes(response.status)
                          ? t('You cannot import a statement for this account.')
                          : response.status === 429
                            ? t(
                                  'Too many attempts. Wait a moment and try again.',
                              )
                            : action === 'commit'
                              ? t(
                                    'The import could not be confirmed. Check the transactions and preview the same file again.',
                                )
                              : t('The preview could not load. Try again.'),
                ]);
                return;
            }
            const payload = (await response.json()) as Preview | ImportResult;
            if (stop.signal.aborted) return;
            if (payload.bank?.id !== selection.bankId || !payload.counts)
                throw new Error('Unexpected bank import response');
            if (
                action === 'preview' &&
                'rows' in payload &&
                Array.isArray(payload.rows)
            ) {
                setReview({
                    preview: payload,
                    file: selection.file,
                    bankId: selection.bankId,
                });
            } else if (
                action === 'commit' &&
                !('rows' in payload) &&
                Number.isInteger(payload.counts.inserted)
            ) {
                setReview(null);
                setCompleted(payload);
                setFile(null);
                router.reload({ only: ['data'] });
            } else {
                throw new Error('Unexpected bank import response');
            }
        } catch {
            if (stop.signal.aborted) return;
            if (action === 'commit') setReview(null);
            setErrors([
                action === 'commit'
                    ? t(
                          'The import could not be confirmed. Check the transactions and preview the same file again.',
                      )
                    : t('The preview could not load. Try again.'),
            ]);
        } finally {
            if (active.current === stop && !stop.signal.aborted) {
                active.current = null;
                setStage(null);
            }
        }
    };
    const startPreview = () => {
        if (!file || !bank) return;
        const issue = validateFile(file);
        if (issue) {
            setErrors([issue]);
            return;
        }
        void request('preview', { file, bankId: bank.id });
    };
    const preview = review?.preview;
    const receipt = preview?.receipt;
    const mayCommit =
        !!review &&
        !!receipt &&
        review.file === file &&
        review.bankId === bank?.id &&
        review.preview.counts.new > 0 &&
        review.preview.counts.conflicts === 0;
    return (
        <div
            id="bank-statement-import"
            className="bank-import"
            aria-busy={!!stage}
        >
            <Panel
                className="bank-import-controls"
                aria-labelledby={title}
                title={
                    <span className="bank-import-heading">
                        <span id={title} ref={titleRef} tabIndex={-1}>
                            {t('Import bank statement')}
                        </span>
                        <HelpTip label={t('CSV format and rules')}>
                            {t(
                                'Use the four column names shown below. Dates use YYYY-MM-DD. Use a dot for decimals, no grouping and up to four decimal places. Positive amounts are money in; negative amounts are money out. Use the bank account’s three-letter currency.',
                            )}
                        </HelpTip>
                    </span>
                }
                description={entity.name}
                actions={
                    !completed && (
                        <a
                            href={template}
                            download="bank-statement-template.csv"
                            className="v-button v-secondary v-size-md"
                        >
                            <Download size={15} aria-hidden="true" />
                            {t('Download CSV template')}
                        </a>
                    )
                }
            >
                {completed ? (
                    <>
                        <h3 ref={resultRef} tabIndex={-1}>
                            {t('Import complete')}
                        </h3>
                        <p role="status">
                            {displayBank(completed.bank)} ·{' '}
                            {tc(
                                ':count new transaction imported|:count new transactions imported',
                                completed.counts.inserted,
                            )}
                            {' · '}
                            {tc(
                                ':count duplicate skipped|:count duplicates skipped',
                                completed.counts.duplicates,
                            )}
                        </p>
                        <p className="fw-empty">
                            {t(
                                'Imported transactions are unreconciled. No journal entries were posted.',
                            )}
                        </p>
                        <div className="bank-import-actions">
                            <Button onClick={close}>{t('Close')}</Button>
                            <Button
                                variant="primary"
                                onClick={() => {
                                    setCompleted(null);
                                    requestAnimationFrame(() =>
                                        titleRef.current?.focus(),
                                    );
                                }}
                            >
                                {t('Import another file')}
                            </Button>
                        </div>
                    </>
                ) : (
                    <form
                        className="bank-import-form"
                        onSubmit={(event) => {
                            event.preventDefault();
                            startPreview();
                        }}
                    >
                        <div className="bank-import-instructions">
                            <p id={guidance} className="fw-empty">
                                {t(
                                    'Preview first. No transactions are saved until you confirm. Maximum 1 MB and 1,000 rows.',
                                )}
                            </p>
                            <code className="bank-import-columns">
                                booked_on,reference,amount,currency
                            </code>
                        </div>
                        <div className="bank-import-fields">
                            <div className="bank-import-field">
                                <span>{t('Bank account')}</span>
                                <Combobox
                                    label={t('Bank account')}
                                    placeholder={t('Choose a bank account')}
                                    options={banks.map((item) => ({
                                        value: item.id,
                                        label:
                                            displayBank(item) +
                                            (item.maskedNumber
                                                ? ' · ' + item.maskedNumber
                                                : ''),
                                    }))}
                                    required
                                    value={bankId ?? ''}
                                    onChange={selectBank}
                                    disabled={!!stage}
                                />
                            </div>
                            <div className="bank-import-field">
                                <span>{t('Statement CSV file')}</span>
                                <div className="bank-import-file">
                                    <input
                                        className="bank-import-file-input"
                                        id={csvInput}
                                        type="file"
                                        name="file"
                                        accept=".csv,text/csv"
                                        required
                                        aria-describedby={
                                            csvName + ' ' + guidance
                                        }
                                        disabled={!!stage}
                                        onChange={(event) =>
                                            selectFile(
                                                event.currentTarget
                                                    .files?.[0] ?? null,
                                            )
                                        }
                                    />
                                    <label
                                        htmlFor={csvInput}
                                        className="v-button v-secondary v-size-md bank-import-file-trigger"
                                    >
                                        {t('Choose CSV file')}
                                    </label>
                                    <span
                                        id={csvName}
                                        className="bank-import-file-name"
                                    >
                                        {file?.name || t('No file selected')}
                                    </span>
                                </div>
                            </div>
                        </div>
                        {errors.length > 0 && (
                            <ul
                                className="bank-import-errors fw-notice"
                                ref={errorsRef}
                                tabIndex={-1}
                                data-tone="bad"
                                role="alert"
                            >
                                {errors.map((error, i) => (
                                    <li key={i}>{error}</li>
                                ))}
                            </ul>
                        )}
                        <div className="bank-import-actions">
                            <Button
                                onClick={close}
                                disabled={stage === 'commit'}
                            >
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant={preview ? 'secondary' : 'primary'}
                                loading={stage === 'preview'}
                                disabled={
                                    !file ||
                                    !bank ||
                                    !!validateFile(file) ||
                                    !!stage
                                }
                            >
                                <FileCheck size={16} aria-hidden="true" />
                                {t(preview ? 'Preview again' : 'Preview CSV')}
                            </Button>
                        </div>
                    </form>
                )}
            </Panel>
            {preview && review && (
                <Panel
                    className="bank-import-preview"
                    title={t('Statement preview')}
                    description={displayBank(preview.bank)}
                >
                    <h3 tabIndex={-1} ref={resultRef}>
                        {t('Review before importing')}
                    </h3>
                    <dl className="bank-import-counts">
                        {[
                            [t('CSV rows'), preview.counts.total],
                            [t('New rows'), preview.counts.new],
                            [
                                t('Matching duplicates'),
                                preview.counts.duplicates,
                            ],
                            [
                                t('Conflicting references'),
                                preview.counts.conflicts,
                            ],
                        ].map(([label, n]) => (
                            <div key={label}>
                                <dt>{label}</dt>
                                <dd>{f.number(Number(n))}</dd>
                            </div>
                        ))}
                    </dl>
                    {preview.counts.conflicts > 0 ? (
                        <p className="fw-notice" data-tone="bad" role="alert">
                            {t(
                                'A reference has different details within the CSV or against an existing transaction. Correct the file and preview it again before importing.',
                            )}
                        </p>
                    ) : preview.counts.new === 0 ? (
                        <p className="fw-notice">
                            {t(
                                'No new transactions. Matching duplicates will not be imported again.',
                            )}
                        </p>
                    ) : (
                        <div className="bank-import-confirm">
                            <p className="fw-empty">
                                {t(
                                    'Only new transactions will be imported. Matching duplicates are skipped. Nothing is posted or reconciled.',
                                )}
                                {preview.expiresAt &&
                                    Number.isFinite(
                                        Date.parse(preview.expiresAt),
                                    ) && (
                                        <>
                                            {' '}
                                            {t('Preview expires :time.', {
                                                time: f.dateTime(
                                                    preview.expiresAt,
                                                ),
                                            })}
                                        </>
                                    )}
                            </p>
                            {mayCommit && (
                                <Button
                                    variant="primary"
                                    loading={stage === 'commit'}
                                    disabled={!!stage}
                                    onClick={() =>
                                        void request('commit', {
                                            file: review.file,
                                            bankId: review.bankId,
                                            receipt,
                                        })
                                    }
                                >
                                    <Upload size={16} aria-hidden="true" />
                                    {tc(
                                        'Confirm import of :count new row|Confirm import of :count new rows',
                                        preview.counts.new,
                                    )}
                                </Button>
                            )}
                        </div>
                    )}
                    <DataTable
                        title={t('Preview rows')}
                        rows={preview.rows
                            .map((row) => ({ ...row, id: row.row }))
                            .sort(
                                (a, b) =>
                                    priority[a.status] - priority[b.status] ||
                                    a.row - b.row,
                            )}
                        pageSize={10}
                        columns={[
                            {
                                key: 'row',
                                label: t('CSV row'),
                                value: (row) => row.row,
                            },
                            {
                                key: 'reference',
                                label: t('Reference'),
                                phone: 'title',
                                value: (row) => row.reference,
                                render: (row) => (
                                    <span>
                                        <small className="bank-import-phone-row">
                                            {t('Row :row', { row: row.row })}{' '}
                                            ·{' '}
                                        </small>
                                        {row.reference}
                                    </span>
                                ),
                            },
                            {
                                key: 'date',
                                label: t('Date'),
                                phone: 'meta',
                                value: (row) => row.booked_on,
                                render: (row) => f.date(row.booked_on),
                            },
                            {
                                key: 'amount',
                                label: t('Amount'),
                                phone: 'meta',
                                value: (row) => row.amount,
                                sortable: false,
                                render: (row) =>
                                    f.decimal(row.amount) + ' ' + row.currency,
                                align: 'right',
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                phone: 'meta',
                                filter: true,
                                value: (row) => labels[row.status],
                                render: (row) => (
                                    <span
                                        className="fw-chip"
                                        data-tone={
                                            row.status === 'conflict'
                                                ? 'bad'
                                                : row.status === 'new'
                                                  ? 'good'
                                                  : undefined
                                        }
                                    >
                                        {labels[row.status]}
                                    </span>
                                ),
                            },
                        ]}
                    />
                </Panel>
            )}
        </div>
    );
}
