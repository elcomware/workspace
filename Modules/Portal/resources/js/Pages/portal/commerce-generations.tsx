import { Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    ChevronRight,
    Download,
    FilePenLine,
    FileCheck2,
    Clock3,
    ShieldCheck,
    RotateCw,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { Input } from '@/components/ui/input';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Phase =
    | 'not_submitted'
    | 'reserved'
    | 'running'
    | 'uncertain'
    | 'confirmed_no_output'
    | 'completed'
    | 'result_unavailable'
    | 'unavailable';

type GenerationFormKind = 'signature' | 'letterhead';

type Grant = {
    id: number;
    titleEn: string;
    titleFr: string;
    reference: string;
    startsAt: string;
    expiresAt: string | null;
    issuedAt: string;
    phase: Phase;
    resultRetained: boolean;
    resultKind: GenerationFormKind | null;
    resultExpiresAt: string | null;
};
type Selected = Grant & {
    formKind: GenerationFormKind | null;
    reviewHandle: string | null;
    submitUrl: string | null;
    resultUrl: string | null;
    csrf: string | null;
};
type Props = {
    generations: Grant[];
    page: number;
    hasMore: boolean;
    selected: Selected | null;
};

const labels: Record<Phase, string> = {
    not_submitted: 'Not submitted',
    reserved: 'Generation reserved',
    running: 'Generation started',
    uncertain: 'Outcome uncertain',
    confirmed_no_output: 'No output generated',
    completed: 'Result recorded',
    result_unavailable: 'Result no longer available',
    unavailable: 'Generation unavailable',
};

const signatureFields = [
    { key: 'name', label: 'Name', max: 80, type: 'text', required: true },
    { key: 'email', label: 'Email', max: 254, type: 'email', required: true },
    { key: 'organization', label: 'Organisation', max: 100, type: 'text' },
    { key: 'title', label: 'Job title', max: 80, type: 'text' },
    { key: 'phone', label: 'Phone', max: 32, type: 'tel' },
    { key: 'website', label: 'Website', max: 180, type: 'url' },
] as const;

const letterheadFields = [
    {
        key: 'organization',
        label: 'Organisation',
        max: 100,
        type: 'text',
        required: true,
    },
    { key: 'tagline', label: 'Tagline', max: 100, type: 'text' },
    { key: 'address', label: 'Address', max: 180, type: 'text' },
    { key: 'email', label: 'Email', max: 254, type: 'email' },
    { key: 'phone', label: 'Phone', max: 32, type: 'tel' },
    { key: 'website', label: 'Website', max: 180, type: 'url' },
] as const;

function DocumentForm({ selected }: { selected: Selected }) {
    const { t } = useT();
    const letterhead = selected.formKind === 'letterhead';
    const fieldDefinitions = letterhead ? letterheadFields : signatureFields;
    const [fields, setFields] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !selected.submitUrl ||
            !selected.reviewHandle ||
            !selected.formKind ||
            busy
        )
            return;
        setBusy(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((value) => value.startsWith('XSRF-TOKEN='));
            const response = await fetch(selected.submitUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify({ review: selected.reviewHandle, fields }),
            });
            const result = (await response.json()) as {
                next?: string;
                message?: string;
            };
            if (
                response.ok &&
                result.next?.startsWith('/portal/commerce/generations?')
            ) {
                setFields({});
                router.visit(result.next);
            } else {
                setError(
                    result.message ?? t('Generation access is unavailable.'),
                );
            }
        } catch {
            setError(t('Generation access is unavailable.'));
        } finally {
            setBusy(false);
        }
    }
    return (
        <form className="buyer-generation-form" onSubmit={submit}>
            <div className="buyer-generation-fields">
                {fieldDefinitions.map((field) => (
                    <label key={field.key}>
                        <span>
                            {t(field.label)}{' '}
                            {'required' in field && field.required ? '*' : ''}
                        </span>
                        <Input
                            type={field.type}
                            name={field.key}
                            maxLength={field.max}
                            required={'required' in field && field.required}
                            value={fields[field.key] ?? ''}
                            onChange={(event) =>
                                setFields((old) => ({
                                    ...old,
                                    [field.key]: event.target.value,
                                }))
                            }
                            autoComplete="off"
                            disabled={busy}
                        />
                    </label>
                ))}
            </div>
            <small className="buyer-generation-note">
                {t(
                    letterhead
                        ? 'One letterhead per approved generation. Check your details before submitting.'
                        : 'One signature per approved generation. Check your details before submitting.',
                )}
            </small>
            {error && <p role="alert">{error}</p>}
            <Button type="submit" variant="primary" size="sm" loading={busy}>
                <FilePenLine size={16} />{' '}
                {t(letterhead ? 'Generate letterhead' : 'Generate signature')}
            </Button>
        </form>
    );
}

export default function CommerceGenerations({
    generations,
    page,
    hasMore,
    selected,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const fr = locale.startsWith('fr');
    const path = '/portal/commerce/generations';
    const selectedPath = selected
        ? path + '?page=' + page + '&grant=' + selected.id
        : path;
    return (
        <ClientShell
            title={t('Generated documents')}
            projects={[]}
            commerceOrdersUrl="/portal/commerce/orders"
        >
            <div className="buyer-orders buyer-downloads">
                <Panel
                    title={
                        <>
                            <FilePenLine size={19} /> {t('Generated documents')}
                        </>
                    }
                    actions={
                        <Link
                            href="/portal/commerce/orders"
                            className="buyer-link"
                        >
                            {t('My orders')} <ArrowRight size={15} />
                        </Link>
                    }
                >
                    {generations.length === 0 ? (
                        <div className="buyer-empty">
                            <FilePenLine size={32} />
                            <h3>{t('No generation access issued')}</h3>
                            <p>
                                {t(
                                    'Approved document tools appear here after access is issued.',
                                )}
                            </p>
                        </div>
                    ) : (
                        <ul className="buyer-download-list buyer-generation-list">
                            {generations.map((item) => (
                                <li key={item.id}>
                                    <Link
                                        href={
                                            path +
                                            '?page=' +
                                            page +
                                            '&grant=' +
                                            item.id
                                        }
                                        aria-current={
                                            selected?.id === item.id
                                                ? 'true'
                                                : undefined
                                        }
                                        preserveScroll
                                    >
                                        <span className="v-icon-tile">
                                            <FilePenLine size={20} />
                                        </span>
                                        <span className="buyer-download-name">
                                            <strong>
                                                {fr
                                                    ? item.titleFr
                                                    : item.titleEn}
                                            </strong>
                                            <small>{item.reference}</small>
                                        </span>
                                        <span className="buyer-generation-phase">
                                            {t(labels[item.phase])}
                                        </span>
                                        <ChevronRight size={16} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                    {(page > 1 || hasMore) && (
                        <div className="buyer-pagination">
                            {page > 1 && (
                                <Link href={path + '?page=' + (page - 1)}>
                                    <ArrowLeft size={16} /> {t('Previous')}
                                </Link>
                            )}
                            <span>
                                {t('Page')} {f.number(page)}
                            </span>
                            {hasMore && (
                                <Link href={path + '?page=' + (page + 1)}>
                                    {t('Next')} <ArrowRight size={16} />
                                </Link>
                            )}
                        </div>
                    )}
                </Panel>
                <Panel
                    title={
                        <>
                            <ShieldCheck size={19} /> {t('Document generation')}
                        </>
                    }
                    className="buyer-download-inspector"
                >
                    {selected ? (
                        <>
                            <div className="buyer-order-product">
                                <span className="v-icon-tile">
                                    <FilePenLine size={22} />
                                </span>
                                <div>
                                    <strong>
                                        {fr
                                            ? selected.titleFr
                                            : selected.titleEn}
                                    </strong>
                                    <small>{selected.reference}</small>
                                </div>
                            </div>
                            <dl className="buyer-download-facts">
                                <div>
                                    <dt>{t('Status')}</dt>
                                    <dd>{t(labels[selected.phase])}</dd>
                                </div>
                                <div>
                                    <dt>{t('Access ends')}</dt>
                                    <dd>
                                        {selected.expiresAt
                                            ? f.dateTime(selected.expiresAt)
                                            : t('No expiry')}
                                    </dd>
                                </div>
                                {selected.resultExpiresAt && (
                                    <div>
                                        <dt>{t('Result retained until')}</dt>
                                        <dd>
                                            {f.dateTime(
                                                selected.resultExpiresAt,
                                            )}
                                        </dd>
                                    </div>
                                )}
                            </dl>
                            {selected.submitUrl &&
                            selected.reviewHandle &&
                            selected.formKind ? (
                                <DocumentForm
                                    key={selected.id}
                                    selected={selected}
                                />
                            ) : selected.resultUrl && selected.csrf ? (
                                <form method="post" action={selected.resultUrl}>
                                    {selected.resultKind === 'letterhead' && (
                                        <p className="buyer-generation-note">
                                            {t(
                                                'Open the downloaded HTML in your browser and print on A4, or choose Save as PDF.',
                                            )}
                                        </p>
                                    )}
                                    <input
                                        type="hidden"
                                        name="_token"
                                        value={selected.csrf}
                                    />
                                    <Button
                                        variant="primary"
                                        size="sm"
                                        type="submit"
                                    >
                                        <Download size={16} />{' '}
                                        {t('Check and download result')}
                                    </Button>
                                </form>
                            ) : selected.phase === 'reserved' ||
                              selected.phase === 'running' ? (
                                <div className="buyer-download-status">
                                    <Clock3 size={16} />
                                    <span>
                                        {t(
                                            'Your request has not produced a result yet.',
                                        )}
                                    </span>
                                    <Link
                                        href={selectedPath}
                                        className="buyer-link"
                                        preserveScroll
                                    >
                                        <RotateCw size={14} />{' '}
                                        {t('Refresh status')}
                                    </Link>
                                </div>
                            ) : selected.phase === 'completed' ? (
                                <p className="buyer-download-status">
                                    <FileCheck2 size={16} />{' '}
                                    {t('Result access currently unavailable')}
                                </p>
                            ) : (
                                <p className="buyer-download-status">
                                    <ShieldCheck size={16} />{' '}
                                    {t('Generation access is unavailable.')}
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="buyer-download-status">
                            {t('Select a document to view its status.')}
                        </p>
                    )}
                </Panel>
            </div>
        </ClientShell>
    );
}
