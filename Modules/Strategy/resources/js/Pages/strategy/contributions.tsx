import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { SplitPane } from '@/components/design-system/SplitPane';
import { useFormat, type Formatter } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    ClipboardCheck,
    Clock3,
    Flag,
    Link2,
    LockKeyhole,
    Plus,
    Target,
    Undo2,
} from 'lucide-react';
import { useEffect, useState, type ComponentProps } from 'react';
import '@Modules/Strategy/resources/css/strategy.css';

type View = 'mine' | 'queue' | 'all';
type ReturnContext = {
    view: View;
    page: number;
    search: string;
    source?: 'my-work';
};
function withContext(
    path: string,
    context: ReturnContext,
    extra: Record<string, string | number> = {},
) {
    const params = new URLSearchParams();
    Object.entries({ ...context, ...extra }).forEach(([key, value]) => {
        if (value !== undefined && value !== '') params.set(key, String(value));
    });
    return path + '?' + params.toString();
}
type Definition = {
    definition_id: number;
    revision: number;
    title: string;
    pillar: string;
    status: string;
    baseline: string;
    target: string;
    unit: string;
    method: string;
    direction: string;
    reason: string | null;
    measurement_kind: 'scalar' | 'ratio';
    starts: string;
    ends: string;
};
type Summary = Pick<
    Definition,
    | 'definition_id'
    | 'revision'
    | 'title'
    | 'pillar'
    | 'status'
    | 'target'
    | 'unit'
    | 'measurement_kind'
    | 'starts'
    | 'ends'
> & { id: number; scope: string; subject: string | null; relationship: string };
type Checkin = {
    id: number;
    definition_id: number;
    definition: Definition;
    revision: number;
    status: string;
    period_start: string;
    period_end: string;
    observed_on: string;
    kind: 'scalar' | 'ratio';
    value: string | null;
    numerator: string | null;
    denominator: string | null;
    note: string;
    reason: string | null;
    can_decide: boolean;
    can_correct: boolean;
};
type PinnedWindow = {
    id: number;
    start: string;
    end: string;
    definition: Definition;
};
type Detail = Definition & {
    id: number;
    scope: string;
    subject: string | null;
    parent_title: string | null;
    objective_title: string | null;
    indicator_name: string | null;
    relationship: string;
    validated_definition: Definition | null;
    can_submit: boolean;
    can_revise: boolean;
    can_decide: boolean;
    can_checkin: boolean;
    can_personal_todo: boolean;
    pending_windows: PinnedWindow[];
    history: Definition[];
    history_total: number;
    history_page: number;
    history_last_page: number;
    checkins: Checkin[];
    checkin_total: number;
    checkin_page: number;
    checkin_last_page: number;
};
const statusKeys: Record<string, string> = {
    draft: 'Draft',
    submitted: 'Awaiting validation',
    validated: 'Validated',
    returned: 'Returned',
};
const scopeKeys: Record<string, string> = {
    organization: 'Company',
    unit: 'Business unit',
    team: 'Team',
    employee: 'Employee',
};
const pillarKeys: Record<string, string> = {
    people: 'People',
    process: 'Process',
    purpose: 'Purpose',
};
function displayDecimal(fmt: Formatter, value: string | null) {
    return value === null
        ? '—'
        : fmt.decimal(value.replace(/(\.\d*?[1-9])0+$|\.0+$/, '$1'));
}
function State({ value }: { value: string }) {
    const { t } = useT();
    return (
        <span
            className={
                'dir-badge ' +
                (value === 'validated'
                    ? 'is-ok'
                    : value === 'submitted'
                      ? 'is-warn'
                      : '')
            }
        >
            {t(statusKeys[value] ?? value)}
        </span>
    );
}
function Errors({ errors }: { errors: Record<string, string> }) {
    return Object.keys(errors).length > 0 ? (
        <div role="alert" className="dir-stack-sm">
            {Object.values(errors).map((error, i) => (
                <p key={i}>{error}</p>
            ))}
        </div>
    ) : null;
}
type ChoiceRow = {
    id: number;
    label: string;
    no_account?: boolean;
    unit?: string;
    direction?: string;
    starts?: string;
    ends?: string;
};
type ChoiceResult = { scopes: string[]; items: ChoiceRow[]; more: boolean };
function useChoices(
    base: string,
    params: Record<string, string>,
    enabled = true,
) {
    const [result, setResult] = useState<ChoiceResult>({
        scopes: [],
        items: [],
        more: false,
    });
    const [loading, setLoading] = useState(false);
    const [failed, setFailed] = useState(false);
    const query = new URLSearchParams(params).toString();
    useEffect(() => {
        if (!enabled) {
            setResult({ scopes: [], items: [], more: false });
            setFailed(false);
            return;
        }
        const controller = new AbortController();
        setResult({ scopes: [], items: [], more: false });
        setLoading(true);
        setFailed(false);
        fetch(base + '/choices?' + query, {
            signal: controller.signal,
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('Choice request failed');
                return (await response.json()) as ChoiceResult;
            })
            .then((value) => {
                if (!controller.signal.aborted) setResult(value);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [base, query, enabled]);
    return { result, loading, failed };
}
function RemoteChoice({
    base,
    params,
    label,
    value,
    onChange,
    optional = false,
    enabled = true,
}: {
    base: string;
    params: Record<string, string>;
    label: string;
    value: string;
    onChange: (row: ChoiceRow | null) => void;
    optional?: boolean;
    enabled?: boolean;
}) {
    const { t } = useT();
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [selected, setSelected] = useState<ChoiceRow | null>(null);
    const { result, loading, failed } = useChoices(
        base,
        { ...params, search, page: String(page) },
        enabled,
    );
    const choices = [
        ...(optional ? [{ value: '', label: t('None') }] : []),
        ...result.items.map((row) => ({
            value: String(row.id),
            label:
                row.label +
                (row.no_account ? ' · ' + t('No Workspace account') : ''),
        })),
    ];
    if (
        selected &&
        String(selected.id) === value &&
        !choices.some((choice) => choice.value === value)
    )
        choices.push({ value, label: selected.label });
    return (
        <div className="dir-stack-sm">
            {(result.more || page > 1 || search !== '' || failed) && (
                <label className="dir-field">
                    {t('Find :name', { name: label })}
                    <input
                        className="dir-input"
                        value={search}
                        disabled={!enabled}
                        onChange={(e) => {
                            setSearch(e.target.value);
                            setPage(1);
                        }}
                        maxLength={120}
                    />
                </label>
            )}
            <LabelledChoice
                label={label}
                value={value}
                options={choices}
                disabled={!enabled || loading || failed}
                required={!optional}
                placeholder={loading ? t('Loading…') : t('Choose')}
                onChange={(id) => {
                    const row =
                        result.items.find((item) => String(item.id) === id) ??
                        (selected && String(selected.id) === id
                            ? selected
                            : null);
                    setSelected(row);
                    onChange(row);
                }}
            />
            {failed && (
                <p role="alert">{t('Could not load choices. Search again.')}</p>
            )}
            {(page > 1 || result.more) && (
                <div className="dir-row-actions">
                    <Button
                        disabled={page === 1 || loading}
                        onClick={() => setPage((p) => p - 1)}
                    >
                        {t('Previous')}
                    </Button>
                    <Button
                        disabled={!result.more || loading}
                        onClick={() => setPage((p) => p + 1)}
                    >
                        {t('Next')}
                    </Button>
                </div>
            )}
        </div>
    );
}
function LabelledChoice(props: ComponentProps<typeof Combobox>) {
    return (
        <div className="dir-field">
            <span>{props.label}</span>
            <Combobox {...props} />
        </div>
    );
}
function NewContribution({
    base,
    actionUrl,
    ownSubjects,
    onCancel,
}: {
    base: string;
    actionUrl: string;
    ownSubjects?: ChoiceRow[];
    onCancel: () => void;
}) {
    const { t } = useT();
    const self = ownSubjects !== undefined;
    const scopes = useChoices(base, { kind: 'scopes' }, !self);
    const form = useForm({
        scope: self ? 'employee' : '',
        subject_id: ownSubjects?.length === 1 ? String(ownSubjects[0].id) : '',
        objective_id: '',
        indicator_id: '',
        parent_id: '',
        relationship: 'supporting',
        definition: {
            title: '',
            baseline: '0',
            target: '',
            unit: '',
            direction: 'increase',
            starts: '',
            ends: '',
            method: '',
            measurement_kind: 'scalar',
        },
    });
    const data = form.data;
    const definition = data.definition;
    const update = (key: keyof typeof definition, value: string) =>
        form.setData('definition', { ...definition, [key]: value });
    const context = {
        scope: data.scope,
        subject: data.subject_id,
        objective: data.objective_id,
    };
    const scopeReady =
        !!data.scope && (data.scope === 'organization' || !!data.subject_id);
    const resetScope = (scope: string) =>
        form.setData({
            ...data,
            scope,
            subject_id: '',
            objective_id: '',
            indicator_id: '',
            parent_id: '',
        });
    const fields: [keyof typeof definition, string][] = [
        ['baseline', 'Baseline'],
        ['target', 'Target'],
        ['unit', 'Measurement unit'],
    ];
    return (
        <Panel
            title={t(self ? 'New objective' : 'New contribution')}
            description={
                self
                    ? undefined
                    : t(
                          'Connect an objective to a company, unit, team or employee.',
                      )
            }
        >
            <form
                className="dir-stack contribution-create"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.transform((v) => ({
                        ...v,
                        subject_id: v.subject_id || null,
                        indicator_id: v.indicator_id || null,
                        parent_id: v.parent_id || null,
                    }));
                    form.post(actionUrl, {
                        onSuccess: onCancel,
                        preserveScroll: true,
                    });
                }}
            >
                <div className="contribution-create-columns">
                    <Panel
                        className="contribution-create-group"
                        title={
                            <>
                                <Link2 size={16} /> {t('Strategic objective')}
                            </>
                        }
                    >
                        {!self && (
                            <LabelledChoice
                                label={t('Scope')}
                                value={data.scope}
                                options={scopes.result.scopes.map((s) => ({
                                    value: s,
                                    label: t(scopeKeys[s] ?? s),
                                }))}
                                disabled={scopes.loading}
                                required
                                placeholder={t('Choose')}
                                onChange={resetScope}
                            />
                        )}
                        {scopes.failed && (
                            <p role="alert">
                                {t('Could not load choices. Search again.')}
                            </p>
                        )}
                        {self && ownSubjects.length === 1 && (
                            <div className="dir-field">
                                <span>{t('Employee')}</span>
                                <strong>{ownSubjects[0].label}</strong>
                            </div>
                        )}
                        {self && ownSubjects.length > 1 && (
                            <LabelledChoice
                                label={t('Employee')}
                                value={data.subject_id}
                                options={ownSubjects.map((row) => ({
                                    value: String(row.id),
                                    label: row.label,
                                }))}
                                onChange={(subject_id) =>
                                    form.setData({
                                        ...data,
                                        subject_id,
                                        objective_id: '',
                                        indicator_id: '',
                                        parent_id: '',
                                    })
                                }
                                required
                            />
                        )}
                        {!self &&
                            data.scope &&
                            data.scope !== 'organization' && (
                                <RemoteChoice
                                    key={data.scope}
                                    base={base}
                                    params={{
                                        kind: 'subjects',
                                        scope: data.scope,
                                    }}
                                    label={t('For whom')}
                                    value={data.subject_id}
                                    onChange={(row) =>
                                        form.setData({
                                            ...data,
                                            subject_id: row
                                                ? String(row.id)
                                                : '',
                                            objective_id: '',
                                            indicator_id: '',
                                            parent_id: '',
                                        })
                                    }
                                />
                            )}
                        {!self && data.scope === 'employee' && (
                            <HelpTip label={t('Employees without a login')}>
                                {t(
                                    'An employee without a Workspace account can have a unit objective. A team summary must be recorded by the actual team lead and validated independently.',
                                )}
                            </HelpTip>
                        )}
                        <RemoteChoice
                            key={'objective' + data.scope + data.subject_id}
                            base={base}
                            params={{ kind: 'objectives', ...context }}
                            enabled={scopeReady}
                            label={t('Strategic objective')}
                            value={data.objective_id}
                            onChange={(row) =>
                                form.setData({
                                    ...data,
                                    objective_id: row ? String(row.id) : '',
                                    indicator_id: '',
                                    parent_id: '',
                                })
                            }
                        />
                        <LabelledChoice
                            label={t('Contribution kind')}
                            options={[
                                {
                                    value: 'supporting',
                                    label: t('Supporting contribution'),
                                },
                                {
                                    value: 'candidate_result',
                                    label: t('Candidate result'),
                                },
                            ]}
                            value={data.relationship}
                            onChange={(v) => form.setData('relationship', v)}
                        />
                        <RemoteChoice
                            key={'indicator' + data.objective_id}
                            base={base}
                            params={{ kind: 'indicators', ...context }}
                            enabled={scopeReady && !!data.objective_id}
                            optional={data.relationship === 'supporting'}
                            label={t('Indicator')}
                            value={data.indicator_id}
                            onChange={(row) =>
                                form.setData({
                                    ...data,
                                    indicator_id: row ? String(row.id) : '',
                                    definition: {
                                        ...definition,
                                        unit: row?.unit ?? definition.unit,
                                        direction:
                                            row?.direction ??
                                            definition.direction,
                                    },
                                })
                            }
                        />
                        {data.scope !== 'organization' && (
                            <RemoteChoice
                                key={'parent' + data.objective_id}
                                base={base}
                                params={{ kind: 'parents', ...context }}
                                enabled={scopeReady && !!data.objective_id}
                                optional
                                label={t('Parent contribution')}
                                value={data.parent_id}
                                onChange={(row) =>
                                    form.setData({
                                        ...data,
                                        parent_id: row ? String(row.id) : '',
                                        definition: {
                                            ...definition,
                                            starts:
                                                row?.starts?.slice(0, 10) ??
                                                definition.starts,
                                            ends:
                                                row?.ends?.slice(0, 10) ??
                                                definition.ends,
                                        },
                                    })
                                }
                            />
                        )}
                    </Panel>
                    <Panel
                        className="contribution-create-group"
                        title={
                            <>
                                <Flag size={16} /> {t('Goal')}
                            </>
                        }
                    >
                        <label className="dir-field">
                            {t('Goal')}
                            <input
                                className="dir-input"
                                value={definition.title}
                                required
                                onChange={(e) =>
                                    update('title', e.target.value)
                                }
                            />
                        </label>
                        <div className="dir-form-row">
                            {fields.map(([key, label]) => (
                                <label key={key} className="dir-field">
                                    {t(label)}
                                    <input
                                        className="dir-input"
                                        value={definition[key]}
                                        required
                                        onChange={(e) =>
                                            update(key, e.target.value)
                                        }
                                    />
                                </label>
                            ))}
                        </div>
                        <div className="dir-form-row">
                            <LabelledChoice
                                label={t('Direction')}
                                value={definition.direction}
                                options={[
                                    { value: 'increase', label: t('Increase') },
                                    { value: 'decrease', label: t('Decrease') },
                                    { value: 'maintain', label: t('Maintain') },
                                ]}
                                onChange={(v) => update('direction', v)}
                            />
                            <LabelledChoice
                                label={t('Measurement kind')}
                                value={definition.measurement_kind}
                                options={[
                                    {
                                        value: 'scalar',
                                        label: t('Numeric value'),
                                    },
                                    {
                                        value: 'ratio',
                                        label: t('Percentage ratio'),
                                    },
                                ]}
                                onChange={(v) => update('measurement_kind', v)}
                            />
                        </div>
                        <div className="dir-form-row">
                            <label className="dir-field">
                                {t('Period start')}
                                <DateField
                                    required
                                    value={definition.starts}
                                    onChange={(v) => update('starts', v)}
                                    label={t('Period start')}
                                    emptyLabel={t('Select date')}
                                />
                            </label>
                            <label className="dir-field">
                                {t('Period end')}
                                <DateField
                                    required
                                    value={definition.ends}
                                    onChange={(v) => update('ends', v)}
                                    label={t('Period end')}
                                    emptyLabel={t('Select date')}
                                />
                            </label>
                        </div>
                        <label className="dir-field">
                            {t('Measurement method')}
                            <textarea
                                className="dir-textarea"
                                value={definition.method}
                                required
                                maxLength={1500}
                                onChange={(e) =>
                                    update('method', e.target.value)
                                }
                            />
                        </label>
                    </Panel>
                    <Panel
                        className="contribution-create-group contribution-next"
                        title={
                            <>
                                <ClipboardCheck size={16} /> {t('Next steps')}
                            </>
                        }
                    >
                        <State value="draft" />
                        <ol>
                            <li>
                                <LockKeyhole size={17} />
                                <div>
                                    <strong>{t('Save draft')}</strong>
                                    {self && <small>{t('Private')}</small>}
                                </div>
                            </li>
                            <li>
                                <Target size={17} />
                                <strong>{t('Submit for validation')}</strong>
                            </li>
                            <li>
                                <CheckCircle2 size={17} />
                                <strong>{t('Review goal')}</strong>
                            </li>
                            <li>
                                <ClipboardCheck size={17} />
                                <div>
                                    <strong>{t('Add check-in')}</strong>
                                    {self && (
                                        <small>{t('New personal task')}</small>
                                    )}
                                </div>
                            </li>
                        </ol>
                        <HelpTip label={t('About evidence')}>
                            {t(
                                'Validated evidence updates an indicator only for its configured source window.',
                            )}
                        </HelpTip>
                    </Panel>
                </div>
                <Errors errors={form.errors} />
                <div className="dir-row-actions contribution-form-actions">
                    <Button onClick={onCancel}>{t('Cancel')}</Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                        disabled={
                            !scopeReady ||
                            !data.objective_id ||
                            (data.relationship === 'candidate_result' &&
                                !data.indicator_id)
                        }
                    >
                        {t('Save draft')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}
function Decision({
    base,
    revision,
    onCancel,
}: {
    base: string;
    revision?: number;
    onCancel: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        decision: 'validated',
        reason: '',
        ...(revision === undefined ? {} : { revision }),
    });
    return (
        <form
            className="dir-stack"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(base, { preserveScroll: true, onSuccess: onCancel });
            }}
        >
            <LabelledChoice
                label={t('Decision')}
                value={form.data.decision}
                options={[
                    { value: 'validated', label: t('Validate') },
                    { value: 'returned', label: t('Return for correction') },
                ]}
                onChange={(v) => form.setData('decision', v)}
            />
            <label className="dir-field">
                {t('Reason')}
                <textarea
                    className="dir-textarea"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    required={form.data.decision === 'returned'}
                    maxLength={1500}
                />
            </label>
            <Errors errors={form.errors} />
            <div className="dir-row-actions">
                <Button onClick={onCancel}>{t('Cancel')}</Button>
                <Button
                    type="submit"
                    variant="primary"
                    loading={form.processing}
                >
                    {t('Save decision')}
                </Button>
            </div>
        </form>
    );
}
function CheckinForm({
    base,
    definition,
    old,
    window,
    onCancel,
}: {
    base: string;
    definition: Definition;
    old?: Checkin;
    window?: PinnedWindow;
    onCancel: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        definition_id: definition.definition_id,
        revision: old?.revision ?? 0,
        entry: {
            period_start:
                old?.period_start ?? window?.start ?? definition.starts,
            period_end: old?.period_end ?? window?.end ?? '',
            observed_on: old?.observed_on ?? window?.end ?? '',
            kind: definition.measurement_kind,
            value: old?.value ?? '',
            numerator: old?.numerator ?? '',
            denominator: old?.denominator ?? '',
            note: old?.note ?? '',
        },
    });
    const change = (key: keyof typeof form.data.entry, value: string) =>
        form.setData('entry', { ...form.data.entry, [key]: value });
    return (
        <form
            className="dir-stack"
            onSubmit={(e) => {
                e.preventDefault();
                form.transform((data) => ({
                    ...data,
                    entry: {
                        period_start: data.entry.period_start,
                        period_end: data.entry.period_end,
                        observed_on: data.entry.observed_on,
                        kind: data.entry.kind,
                        note: data.entry.note,
                        ...(definition.measurement_kind === 'ratio'
                            ? {
                                  numerator: data.entry.numerator,
                                  denominator: data.entry.denominator,
                              }
                            : { value: data.entry.value }),
                    },
                }));
                form.post(base, { preserveScroll: true, onSuccess: onCancel });
            }}
        >
            <div className="dir-row-actions">
                {definition.title} · {t('Version')} {definition.revision}
            </div>
            <div className="dir-form-row">
                <label className="dir-field">
                    {t('Period start')}
                    <DateField
                        label={t('Period start')}
                        emptyLabel={t('Select date')}
                        value={form.data.entry.period_start}
                        disabled={!!old || !!window}
                        required
                        onChange={(v) => change('period_start', v)}
                    />
                </label>
                <label className="dir-field">
                    {t('Period end')}
                    <DateField
                        label={t('Period end')}
                        emptyLabel={t('Select date')}
                        value={form.data.entry.period_end}
                        disabled={!!old || !!window}
                        required
                        onChange={(v) => change('period_end', v)}
                    />
                </label>
                <label className="dir-field">
                    {t('Observed on')}
                    <DateField
                        label={t('Observed on')}
                        emptyLabel={t('Select date')}
                        value={form.data.entry.observed_on}
                        required
                        onChange={(v) => change('observed_on', v)}
                    />
                </label>
            </div>
            {definition.measurement_kind === 'ratio' ? (
                <div className="dir-form-row">
                    <label className="dir-field">
                        {t('Numerator')}
                        <input
                            className="dir-input"
                            inputMode="decimal"
                            value={form.data.entry.numerator}
                            required
                            onChange={(e) =>
                                change('numerator', e.target.value)
                            }
                        />
                    </label>
                    <label className="dir-field">
                        {t('Denominator')}
                        <input
                            className="dir-input"
                            inputMode="decimal"
                            value={form.data.entry.denominator}
                            required
                            onChange={(e) =>
                                change('denominator', e.target.value)
                            }
                        />
                    </label>
                </div>
            ) : (
                <label className="dir-field">
                    {t('Observed value')} · {definition.unit}
                    <input
                        className="dir-input"
                        inputMode="decimal"
                        value={form.data.entry.value}
                        required
                        onChange={(e) => change('value', e.target.value)}
                    />
                </label>
            )}
            <label className="dir-field">
                {t('Evidence note')}
                <textarea
                    className="dir-textarea"
                    required
                    maxLength={2000}
                    value={form.data.entry.note}
                    onChange={(e) => change('note', e.target.value)}
                />
            </label>
            <Errors errors={form.errors} />
            <div className="dir-row-actions">
                <Button onClick={onCancel}>{t('Cancel')}</Button>
                <Button
                    type="submit"
                    variant="primary"
                    loading={form.processing}
                >
                    {t('Submit check-in')}
                </Button>
            </div>
        </form>
    );
}
function RevisionForm({
    base,
    detail,
    onCancel,
}: {
    base: string;
    detail: Detail;
    onCancel: () => void;
}) {
    const { t } = useT();
    const {
        title,
        baseline,
        target,
        unit,
        direction,
        starts,
        ends,
        method,
        measurement_kind,
    } = detail;
    const form = useForm({
        revision: detail.revision,
        definition: {
            title,
            baseline,
            target,
            unit,
            direction,
            starts,
            ends,
            method,
            measurement_kind,
        },
    });
    const change = (key: keyof typeof form.data.definition, value: string) =>
        form.setData('definition', { ...form.data.definition, [key]: value });
    const fields: [keyof typeof form.data.definition, string][] = [
        ['title', 'Goal'],
        ['baseline', 'Baseline'],
        ['target', 'Target'],
        ['unit', 'Measurement unit'],
        ['starts', 'Period start'],
        ['ends', 'Period end'],
    ];
    return (
        <form
            className="dir-stack"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(base, { preserveScroll: true, onSuccess: onCancel });
            }}
        >
            <div className="dir-form-row">
                {fields.map(([key, label]) => (
                    <label className="dir-field" key={key}>
                        {t(label)}
                        {key === 'starts' || key === 'ends' ? (
                            <DateField
                                label={t(label)}
                                emptyLabel={t('Select date')}
                                value={form.data.definition[key]}
                                required
                                onChange={(v) => change(key, v)}
                            />
                        ) : (
                            <input
                                className="dir-input"
                                value={form.data.definition[key]}
                                required
                                onChange={(e) => change(key, e.target.value)}
                            />
                        )}
                    </label>
                ))}
            </div>
            <div className="dir-form-row">
                <LabelledChoice
                    label={t('Direction')}
                    value={form.data.definition.direction}
                    options={['increase', 'decrease', 'maintain'].map(
                        (value) => ({
                            value,
                            label: t(
                                {
                                    increase: 'Increase',
                                    decrease: 'Decrease',
                                    maintain: 'Maintain',
                                }[value] ?? value,
                            ),
                        }),
                    )}
                    onChange={(v) => change('direction', v)}
                />
                <LabelledChoice
                    label={t('Measurement kind')}
                    value={form.data.definition.measurement_kind}
                    options={[
                        { value: 'scalar', label: t('Numeric value') },
                        { value: 'ratio', label: t('Percentage ratio') },
                    ]}
                    onChange={(v) => change('measurement_kind', v)}
                />
            </div>
            <label className="dir-field">
                {t('Measurement method')}
                <textarea
                    className="dir-textarea"
                    required
                    maxLength={1500}
                    value={form.data.definition.method}
                    onChange={(e) => change('method', e.target.value)}
                />
            </label>
            <Errors errors={form.errors} />
            <div className="dir-row-actions">
                <Button onClick={onCancel}>{t('Cancel')}</Button>
                <Button
                    type="submit"
                    variant="primary"
                    loading={form.processing}
                >
                    {t('Save new revision')}
                </Button>
            </div>
        </form>
    );
}
function DetailView({
    detail,
    base,
    context,
}: {
    detail: Detail;
    base: string;
    context: ReturnContext;
}) {
    const { t } = useT();
    const fmt = useFormat();
    const [action, setAction] = useState<
        'revise' | 'decide' | 'checkin' | 'pinned' | null
    >(null);
    const [pinned, setPinned] = useState<PinnedWindow | null>(null);
    const [entry, setEntry] = useState<{
        kind: 'decide' | 'correct';
        entry: Checkin;
    } | null>(null);
    const form = useForm({ revision: detail.revision });
    const path = base + '/' + detail.id;
    const actionUrl = (url: string) =>
        withContext(url, context, {
            history_page: detail.history_page,
            checkin_page: detail.checkin_page,
        });
    const close = () => {
        setAction(null);
        setEntry(null);
        setPinned(null);
    };
    const pages = (kind: 'history' | 'checkin', page: number, last: number) => (
        <div className="dir-row-actions">
            <Button
                disabled={page <= 1}
                onClick={() =>
                    router.get(
                        base,
                        {
                            ...context,
                            open: detail.id,
                            history_page:
                                kind === 'history'
                                    ? page - 1
                                    : detail.history_page,
                            checkin_page:
                                kind === 'checkin'
                                    ? page - 1
                                    : detail.checkin_page,
                        },
                        { preserveScroll: true },
                    )
                }
            >
                {t('Previous')}
            </Button>
            <span>
                {fmt.number(page)} / {fmt.number(last)}
            </span>
            <Button
                disabled={page >= last}
                onClick={() =>
                    router.get(
                        base,
                        {
                            ...context,
                            open: detail.id,
                            history_page:
                                kind === 'history'
                                    ? page + 1
                                    : detail.history_page,
                            checkin_page:
                                kind === 'checkin'
                                    ? page + 1
                                    : detail.checkin_page,
                        },
                        { preserveScroll: true },
                    )
                }
            >
                {t('Next')}
            </Button>
        </div>
    );
    return (
        <div className="dir-stack-sm contribution-inspector">
            <div className="dir-row-actions contribution-inspector-return">
                <Link
                    className="v-button v-secondary v-size-md"
                    href={withContext(base, context)}
                >
                    <ArrowLeft size={16} />
                    {t('Back to objectives')}
                </Link>
            </div>
            <Panel
                className="contribution-summary"
                title={
                    <span className="contribution-summary-title">
                        <Target size={21} aria-hidden="true" />
                        <span>
                            {detail.title}
                            <small>
                                <State value={detail.status} /> {t('Version')}{' '}
                                {detail.revision}
                            </small>
                        </span>
                    </span>
                }
                description={[
                    t(scopeKeys[detail.scope] ?? detail.scope),
                    detail.subject,
                    t(pillarKeys[detail.pillar] ?? detail.pillar),
                ]
                    .filter(Boolean)
                    .join(' · ')}
                actions={
                    <div className="dir-row-actions">
                        {detail.can_personal_todo && (
                            <Link
                                className="v-button v-secondary v-size-md"
                                href={
                                    '/dashboard?view=mine&organization=' +
                                    encodeURIComponent(base.split('/')[2]) +
                                    '&goal=' +
                                    detail.id
                                }
                            >
                                {t('New personal task')}
                            </Link>
                        )}
                        {detail.can_revise && (
                            <Button
                                onClick={() => {
                                    close();
                                    setAction('revise');
                                }}
                            >
                                {t('New revision')}
                            </Button>
                        )}
                        {detail.can_submit && (
                            <Button
                                variant="primary"
                                loading={form.processing}
                                onClick={() =>
                                    form.post(actionUrl(path + '/submit'))
                                }
                            >
                                {t('Submit for validation')}
                            </Button>
                        )}
                        {detail.can_decide && (
                            <Button
                                variant="primary"
                                onClick={() => {
                                    close();
                                    setAction('decide');
                                }}
                            >
                                {t('Review goal')}
                            </Button>
                        )}
                    </div>
                }
            >
                <dl className="contribution-lineage">
                    {detail.objective_title && (
                        <div>
                            <dt>{t('Strategic objective')}</dt>
                            <dd>{detail.objective_title}</dd>
                        </div>
                    )}
                    {detail.parent_title && (
                        <div>
                            <dt>{t('Parent contribution')}</dt>
                            <dd>{detail.parent_title}</dd>
                        </div>
                    )}
                    {detail.indicator_name && (
                        <div>
                            <dt>{t('Indicator')}</dt>
                            <dd>{detail.indicator_name}</dd>
                        </div>
                    )}
                    <div>
                        <dt>{t('Contribution kind')}</dt>
                        <dd>
                            {t(
                                detail.relationship === 'candidate_result'
                                    ? 'Candidate result'
                                    : 'Supporting contribution',
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Measurement method')}</dt>
                        <dd>{detail.method}</dd>
                    </div>
                </dl>
                <div className="dir-form-row contribution-metrics">
                    <div>
                        <small>{t('Baseline')}</small>
                        <strong>
                            {displayDecimal(fmt, detail.baseline)} {detail.unit}
                        </strong>
                    </div>
                    <div>
                        <small>{t('Target')}</small>
                        <strong>
                            {displayDecimal(fmt, detail.target)} {detail.unit}
                        </strong>
                    </div>
                    <div>
                        <small>{t('Period')}</small>
                        <strong>
                            {fmt.date(detail.starts)} – {fmt.date(detail.ends)}
                        </strong>
                    </div>
                </div>
                {detail.reason && (
                    <p>
                        {t('Reason')}: {detail.reason}
                    </p>
                )}
                <Errors errors={form.errors} />
                {action === 'revise' && (
                    <RevisionForm
                        base={actionUrl(path + '/revise')}
                        detail={detail}
                        onCancel={close}
                    />
                )}
                {action === 'decide' && (
                    <Decision
                        base={actionUrl(path + '/decide')}
                        revision={detail.revision}
                        onCancel={close}
                    />
                )}
            </Panel>
            <Panel
                title={
                    <>
                        <ClipboardCheck size={17} /> {t('Check-ins')}
                    </>
                }
                actions={
                    <div className="dir-row-actions">
                        {detail.can_checkin && (
                            <Button
                                variant="primary"
                                onClick={() => {
                                    close();
                                    setAction('checkin');
                                }}
                            >
                                <ClipboardCheck size={16} />
                                {t('Add check-in')}
                            </Button>
                        )}
                        <HelpTip label={t('About evidence')}>
                            {t(
                                'Validated evidence updates an indicator only for its configured source window.',
                            )}
                        </HelpTip>
                    </div>
                }
            >
                {detail.validated_definition && (
                    <>
                        {detail.validated_definition.definition_id !==
                            detail.definition_id && (
                            <div className="dir-well">
                                <strong>
                                    {t('Validated definition')} · {t('Version')}{' '}
                                    {detail.validated_definition.revision}
                                </strong>
                                <p>
                                    {detail.validated_definition.title} ·{' '}
                                    {t('Target')}:{' '}
                                    {displayDecimal(
                                        fmt,
                                        detail.validated_definition.target,
                                    )}{' '}
                                    {detail.validated_definition.unit} ·{' '}
                                    {fmt.date(
                                        detail.validated_definition.starts,
                                    )}{' '}
                                    –{' '}
                                    {fmt.date(detail.validated_definition.ends)}
                                </p>
                            </div>
                        )}
                        {detail.pending_windows.length > 0 && (
                            <div className="dir-stack-sm">
                                <span className="dir-eyebrow">
                                    {t('Reporting windows')}
                                </span>
                                {detail.pending_windows.map((window) => (
                                    <div
                                        className="dir-spark-meta"
                                        key={window.id}
                                    >
                                        <span>
                                            {fmt.date(window.start)} –{' '}
                                            {fmt.date(window.end)} ·{' '}
                                            {t('Version')}{' '}
                                            {window.definition.revision}
                                        </span>
                                        <Button
                                            size="sm"
                                            onClick={() => {
                                                close();
                                                setPinned(window);
                                                setAction('pinned');
                                            }}
                                        >
                                            {t('Add check-in')}
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        )}
                        {action === 'pinned' && pinned && (
                            <CheckinForm
                                key={pinned.id}
                                base={actionUrl(path + '/checkins')}
                                definition={pinned.definition}
                                window={pinned}
                                onCancel={close}
                            />
                        )}
                        {action === 'checkin' && (
                            <CheckinForm
                                base={actionUrl(path + '/checkins')}
                                definition={detail.validated_definition}
                                onCancel={close}
                            />
                        )}
                    </>
                )}
                {detail.checkins.length === 0 && (
                    <p>{t('No check-ins yet.')}</p>
                )}
                {detail.checkins.map((item) => (
                    <div className="dir-stack-sm objective-entry" key={item.id}>
                        <div className="dir-row-actions">
                            <State value={item.status} />
                            <span>
                                {fmt.date(item.period_start)} –{' '}
                                {fmt.date(item.period_end)}
                            </span>
                            <strong>
                                {item.kind === 'ratio'
                                    ? displayDecimal(fmt, item.numerator) +
                                      ' / ' +
                                      displayDecimal(fmt, item.denominator)
                                    : displayDecimal(fmt, item.value)}{' '}
                                {item.kind === 'scalar'
                                    ? item.definition.unit
                                    : ''}
                            </strong>
                            <span>
                                {t('Version')} {item.revision}
                            </span>
                        </div>
                        <p>{item.note}</p>
                        {item.reason && (
                            <p>
                                {t('Reason')}: {item.reason}
                            </p>
                        )}
                        {(item.can_decide || item.can_correct) && (
                            <div className="dir-row-actions">
                                {item.can_decide && (
                                    <Button
                                        onClick={() => {
                                            close();
                                            setEntry({
                                                kind: 'decide',
                                                entry: item,
                                            });
                                        }}
                                    >
                                        {t('Review check-in')}
                                    </Button>
                                )}
                                {item.can_correct && (
                                    <Button
                                        onClick={() => {
                                            close();
                                            setEntry({
                                                kind: 'correct',
                                                entry: item,
                                            });
                                        }}
                                    >
                                        {t('Correct check-in')}
                                    </Button>
                                )}
                            </div>
                        )}
                        {entry?.entry.id === item.id &&
                            (entry.kind === 'decide' ? (
                                <Decision
                                    base={actionUrl(
                                        base.replace(
                                            '/contributions',
                                            '/contribution-checkins',
                                        ) +
                                            '/' +
                                            item.id +
                                            '/decide',
                                    )}
                                    onCancel={close}
                                />
                            ) : (
                                <CheckinForm
                                    base={actionUrl(path + '/checkins')}
                                    definition={item.definition}
                                    old={item}
                                    onCancel={close}
                                />
                            ))}
                    </div>
                ))}
                {detail.checkin_last_page > 1 &&
                    pages(
                        'checkin',
                        detail.checkin_page,
                        detail.checkin_last_page,
                    )}
            </Panel>
            <Panel title={t('Definition history')}>
                <DataTable
                    id="contribution-history"
                    rows={detail.history.map((row) => ({
                        ...row,
                        id: row.definition_id,
                    }))}
                    pageSize={25}
                    columns={[
                        {
                            key: 'revision',
                            label: t('Version'),
                            value: (r) => r.revision,
                        },
                        {
                            key: 'title',
                            label: t('Goal'),
                            value: (r) => r.title,
                        },
                        {
                            key: 'target',
                            label: t('Target'),
                            value: (r) => r.target + ' ' + r.unit,
                            render: (r) =>
                                displayDecimal(fmt, r.target) + ' ' + r.unit,
                        },
                        {
                            key: 'status',
                            label: t('Status'),
                            value: (r) => t(statusKeys[r.status] ?? r.status),
                            render: (r) => <State value={r.status} />,
                        },
                    ]}
                />
                {detail.history_last_page > 1 &&
                    pages(
                        'history',
                        detail.history_page,
                        detail.history_last_page,
                    )}
            </Panel>
        </div>
    );
}
export default function Contributions({
    organization,
    view,
    items,
    total,
    page,
    search,
    detail,
    can_create,
    self_subjects,
    can_review,
    source,
}: {
    organization: { name: string; slug: string };
    view: View;
    items: Summary[];
    total: number;
    page: number;
    search: string;
    detail: Detail | null;
    can_create: boolean;
    self_subjects: ChoiceRow[];
    can_review: boolean;
    source: 'my-work' | null;
}) {
    const { t } = useT();
    const base = '/work/' + organization.slug + '/strategy/contributions';
    const fmt = useFormat();
    const [creating, setCreating] = useState(false);
    const personal = source === 'my-work';
    const context: ReturnContext = {
        view,
        page,
        search,
        ...(source ? { source } : {}),
    };
    const openDetail = (id: number) =>
        router.get(base, { ...context, open: id });
    const createAllowed = personal
        ? self_subjects.length > 0 && can_create
        : can_create;
    const detailPanel = detail && (
        <DetailView
            key={detail.id + ':' + detail.revision}
            detail={detail}
            base={base}
            context={context}
        />
    );
    const register = (
        <div className="dir-stack-sm contribution-register">
            <DataTable
                id="strategic-contributions"
                rows={items}
                title={t('Objectives')}
                empty={t('No objectives in this view.')}
                serverState={{
                    total,
                    page,
                    perPage: 25,
                    search,
                    sort: null,
                }}
                pageSizes={[25]}
                maxPageSize={25}
                onQueryChange={(q) =>
                    router.get(
                        base,
                        { ...context, page: q.page, search: q.search },
                        { preserveState: true, preserveScroll: true },
                    )
                }
                columns={[
                    {
                        key: 'title',
                        label: t('Goal'),
                        value: (r) => r.title,
                        sortable: false,
                        phone: 'title',
                        render: (r) => (
                            <button
                                className="dt-link contribution-record-link"
                                data-state={r.status}
                                aria-current={
                                    detail?.id === r.id ? 'true' : undefined
                                }
                                onClick={() => openDetail(r.id)}
                            >
                                <span
                                    aria-hidden="true"
                                    className="contribution-record-icon"
                                >
                                    {r.status === 'draft' ? (
                                        <LockKeyhole size={17} />
                                    ) : r.status === 'validated' ? (
                                        <CheckCircle2 size={17} />
                                    ) : r.status === 'returned' ? (
                                        <Undo2 size={17} />
                                    ) : (
                                        <Clock3 size={17} />
                                    )}
                                </span>
                                <span>
                                    <strong>{r.title}</strong>
                                    <small className="contribution-row-meta">
                                        {r.subject ??
                                            t(
                                                scopeKeys[r.scope] ?? r.scope,
                                            )}{' '}
                                        · {t(pillarKeys[r.pillar] ?? r.pillar)}
                                        <br />
                                        {fmt.date(r.ends)}
                                    </small>
                                </span>
                            </button>
                        ),
                    },
                    {
                        key: 'target',
                        label: t('Target'),
                        value: (r) => r.target + ' ' + r.unit,
                        render: (r) =>
                            displayDecimal(fmt, r.target) + ' ' + r.unit,
                        sortable: false,
                    },
                    {
                        key: 'status',
                        label: t('Status'),
                        value: (r) => t(statusKeys[r.status] ?? r.status),
                        render: (r) => (
                            <div className="dir-stack-sm">
                                <State value={r.status} />
                                {view === 'queue' &&
                                    r.status !== 'submitted' && (
                                        <small>{t('Review check-in')}</small>
                                    )}
                            </div>
                        ),
                        sortable: false,
                    },
                ]}
            />
        </div>
    );
    return (
        <div className="dir-root dir-stack contribution-workspace">
            <Head
                title={t('Strategic objectives') + ' — ' + organization.name}
            />
            <div className="contribution-toolbar">
                <div className="dir-row-actions">
                    {personal && (
                        <Link
                            className="v-button v-secondary v-size-md"
                            href={
                                '/dashboard?view=mine&organization=' +
                                encodeURIComponent(organization.slug)
                            }
                        >
                            <ArrowLeft size={16} />
                            {t('My work')}
                        </Link>
                    )}
                    <h1>
                        {t(personal ? 'My objectives' : 'Strategic objectives')}
                    </h1>
                    {!personal && can_review && (
                        <Combobox
                            label={t('Objective views')}
                            value={view}
                            options={[
                                { value: 'mine', label: t('My objectives') },
                                { value: 'queue', label: t('To validate') },
                                { value: 'all', label: t('All authorised') },
                            ]}
                            onChange={(value) => {
                                setCreating(false);
                                router.get(base, { view: value, search });
                            }}
                        />
                    )}
                </div>
                <div className="dir-row-actions">
                    {createAllowed && !creating && (
                        <Button
                            variant="primary"
                            onClick={() => setCreating(true)}
                        >
                            <Plus size={16} />
                            {t(personal ? 'New objective' : 'New contribution')}
                        </Button>
                    )}
                    <HelpTip label={t('About evidence')}>
                        {t(
                            'Validated evidence updates an indicator only for its configured source window.',
                        )}
                    </HelpTip>
                </div>
            </div>
            {creating ? (
                <NewContribution
                    base={base}
                    actionUrl={withContext(base, context)}
                    ownSubjects={personal ? self_subjects : undefined}
                    onCancel={() => setCreating(false)}
                />
            ) : items.length || detailPanel ? (
                <SplitPane
                    id="strategy-contributions"
                    start={register}
                    end={
                        detailPanel || (
                            <Panel title={t('Details')}>
                                <p>{t('Choose a record')}</p>
                            </Panel>
                        )
                    }
                    startLabel={t('Objectives')}
                    endLabel={t('Details')}
                    defaultSize={48}
                    min={32}
                    max={58}
                    stackBelow={960}
                    className="contribution-split"
                />
            ) : (
                register
            )}
        </div>
    );
}
