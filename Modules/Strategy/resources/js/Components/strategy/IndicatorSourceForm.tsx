import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { DateField } from '@/components/v11/DateField';
import { HelpTip } from '@/components/v11/HelpTip';
import { type KpiItem } from './types';

type Choice = { id: number; label: string; detail: string };

export function IndicatorSourceForm({
    kpi,
    base,
    onClose,
}: {
    kpi: KpiItem;
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const options = kpi.allowedSources;
    const initial = Object.keys(options)[0] ?? 'manual';
    const form = useForm({
        period_start: '',
        period_end: '',
        source: initial,
        reducer: options[initial]?.[0] ?? 'latest',
        key_result_id: null as number | null,
        definition_ids: [] as number[],
        reason: '',
    });
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [items, setItems] = useState<Choice[]>([]);
    const [selected, setSelected] = useState<Choice[]>([]);
    const [more, setMore] = useState(false);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState(false);
    const [confirmed, setConfirmed] = useState(false);
    const { source, reducer, period_start, period_end } = form.data;
    const resetChoices = () => {
        setSelected([]);
        setPage(1);
        setSearch('');
        setConfirmed(false);
    };
    useEffect(() => {
        setItems([]);
        setMore(false);
        setLoadError(false);
        setLoading(false);
        if (
            source === 'manual' ||
            !period_start ||
            !period_end ||
            period_end < period_start
        )
            return;
        const controller = new AbortController();
        setLoading(true);
        const timer = window.setTimeout(() => {
            const query = new URLSearchParams({
                source,
                reducer,
                period_start,
                period_end,
                search,
                page: String(page),
            });
            void fetch(base + '/kpis/' + kpi.id + '/source-choices?' + query, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then(async (response) => {
                    if (!response.ok) throw new Error();
                    const result = (await response.json()) as {
                        items: Choice[];
                        more: boolean;
                    };
                    if (!controller.signal.aborted) {
                        setItems(result.items);
                        setMore(result.more);
                    }
                })
                .catch(() => {
                    if (!controller.signal.aborted) setLoadError(true);
                })
                .finally(() => {
                    if (!controller.signal.aborted) setLoading(false);
                });
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [base, kpi.id, source, reducer, period_start, period_end, search, page]);
    const sourceLabel = (v: string) =>
        v === 'manual'
            ? t('Manual reading')
            : v === 'key_result'
              ? t('Key result source')
              : t('Contribution source');
    const reducerLabel = (v: string) =>
        v === 'ratio'
            ? t('Ratio of counts')
            : v === 'single'
              ? t('Single result')
              : v === 'average'
                ? t('Average')
                : v === 'sum'
                  ? t('Total')
                  : t('Latest');
    const choose = (item: Choice) => {
        const single = source === 'key_result' || reducer === 'single';
        const next = selected.some((x) => x.id === item.id)
            ? selected.filter((x) => x.id !== item.id)
            : single
              ? [item]
              : [...selected, item].slice(0, 100);
        setSelected(next);
        setConfirmed(false);
        form.setData((d) => ({
            ...d,
            key_result_id:
                source === 'key_result' ? (next[0]?.id ?? null) : null,
            definition_ids:
                source === 'contribution' ? next.map((x) => x.id) : [],
        }));
    };
    return (
        <form
            className="dir-well dir-stack"
            onSubmit={(e) => {
                e.preventDefault();
                if (!confirmed) return;
                form.transform(
                    ({ key_result_id, definition_ids, ...data }) => ({
                        ...data,
                        ...(data.source === 'key_result'
                            ? { key_result_id }
                            : data.source === 'contribution'
                              ? { definition_ids }
                              : {}),
                    }),
                );
                form.post(base + '/kpis/' + kpi.id + '/source-periods', {
                    preserveScroll: true,
                    onSuccess: onClose,
                });
            }}
        >
            <span className="dir-eyebrow">
                {t('Configure reporting source')}{' '}
                <HelpTip label={t('Reporting windows')}>
                    {t(
                        'Once saved, the source cannot be edited. Choose another window for a new source.',
                    )}
                </HelpTip>
            </span>
            <div className="dir-form-row">
                <label className="dir-field">
                    {t('Period start')}
                    <DateField
                        label={t('Period start')}
                        emptyLabel={t('Select date')}
                        value={period_start}
                        onChange={(v) => {
                            resetChoices();
                            form.setData((d) => ({
                                ...d,
                                period_start: v,
                                key_result_id: null,
                                definition_ids: [],
                            }));
                        }}
                        required
                    />
                </label>
                <label className="dir-field">
                    {t('Period end')}
                    <DateField
                        label={t('Period end')}
                        emptyLabel={t('Select date')}
                        value={period_end}
                        onChange={(v) => {
                            resetChoices();
                            form.setData((d) => ({
                                ...d,
                                period_end: v,
                                key_result_id: null,
                                definition_ids: [],
                            }));
                        }}
                        required
                    />
                </label>
            </div>
            <div className="dir-form-row">
                <label className="dir-field">
                    {t('Source')}
                    <select
                        className="dir-input"
                        aria-label={t('Source')}
                        value={source}
                        onChange={(e) => {
                            const next = e.target.value;
                            resetChoices();
                            form.setData((d) => ({
                                ...d,
                                source: next,
                                reducer: options[next]?.[0] ?? 'latest',
                                key_result_id: null,
                                definition_ids: [],
                            }));
                        }}
                    >
                        {Object.keys(options).map((v) => (
                            <option key={v} value={v}>
                                {sourceLabel(v)}
                            </option>
                        ))}
                    </select>
                </label>
                <label className="dir-field">
                    {t('Calculation')}
                    <select
                        className="dir-input"
                        aria-label={t('Calculation')}
                        value={reducer}
                        onChange={(e) => {
                            resetChoices();
                            const next = e.target.value;
                            form.setData((d) => ({
                                ...d,
                                reducer: next,
                                key_result_id: null,
                                definition_ids: [],
                            }));
                        }}
                    >
                        {(options[source] ?? []).map((v) => (
                            <option key={v} value={v}>
                                {reducerLabel(v)}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            {source !== 'manual' && (
                <div className="dir-stack-sm">
                    <input
                        aria-label={t('Search')}
                        className="dir-input"
                        placeholder={t('Search')}
                        value={search}
                        onChange={(e) => {
                            setSearch(e.target.value);
                            setPage(1);
                        }}
                    />
                    {selected.length > 0 && (
                        <div className="dir-row-actions">
                            {selected.map((item) => (
                                <Button
                                    key={item.id}
                                    size="sm"
                                    onClick={() => choose(item)}
                                >
                                    {item.label} ×
                                </Button>
                            ))}
                        </div>
                    )}
                    {loading ? (
                        <small role="status">{t('Loading…')}</small>
                    ) : loadError ? (
                        <small role="alert">
                            {t('Could not load source choices.')}
                        </small>
                    ) : items.length === 0 ? (
                        <small>{t('No matching sources')}</small>
                    ) : (
                        items.map((item) => (
                            <label key={item.id} className="dir-spark-meta">
                                <span>
                                    {item.label}
                                    {item.detail && (
                                        <small className="dir-muted">
                                            {' '}
                                            · {item.detail}
                                        </small>
                                    )}
                                </span>
                                <input
                                    type="checkbox"
                                    checked={selected.some(
                                        (x) => x.id === item.id,
                                    )}
                                    onChange={() => choose(item)}
                                />
                            </label>
                        ))
                    )}
                    <div className="dir-row-actions">
                        <Button
                            size="sm"
                            disabled={page <= 1}
                            onClick={() => setPage((n) => n - 1)}
                        >
                            {t('Previous')}
                        </Button>
                        <Button
                            size="sm"
                            disabled={!more}
                            onClick={() => setPage((n) => n + 1)}
                        >
                            {t('Next')}
                        </Button>
                    </div>
                </div>
            )}
            <label className="dir-field">
                {t('Reason')}
                <textarea
                    className="dir-textarea"
                    required
                    maxLength={1500}
                    rows={2}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </label>
            <label className="dir-spark-meta">
                <span>{t('Confirm immutable reporting window')}</span>
                <input
                    type="checkbox"
                    checked={confirmed}
                    onChange={(e) => setConfirmed(e.target.checked)}
                />
            </label>
            {Object.values(form.errors).map((error, index) => (
                <small key={index} role="alert">
                    {error}
                </small>
            ))}
            <div className="dir-row-actions">
                <Button
                    variant="primary"
                    type="submit"
                    disabled={
                        !confirmed ||
                        form.processing ||
                        loading ||
                        !period_start ||
                        !period_end ||
                        period_end < period_start ||
                        (source !== 'manual' && selected.length === 0)
                    }
                >
                    {t('Save')}
                </Button>
                <Button onClick={onClose}>{t('Cancel')}</Button>
            </div>
        </form>
    );
}
