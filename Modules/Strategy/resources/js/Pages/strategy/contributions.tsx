import { Button } from '@/components/v11/Button';
import { Combobox } from '@/components/v11/Controls';
import { DateField } from '@/components/v11/DateField';
import { DataTable } from '@/components/v11/DataTable';
import { HelpTip } from '@/components/v11/HelpTip';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    ClipboardCheck,
    Target,
    Workflow,
} from 'lucide-react';
import { useState } from 'react';
import '../../../css/strategy.css';

type View = 'mine' | 'queue' | 'all';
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
};
type Detail = Definition & {
    id: number;
    scope: string;
    subject: string | null;
    parent_title: string | null;
    relationship: string;
    validated_definition: Definition | null;
    can_submit: boolean;
    can_revise: boolean;
    can_decide: boolean;
    can_checkin: boolean;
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
            <Combobox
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
    onCancel,
}: {
    base: string;
    definition: Definition;
    old?: Checkin;
    onCancel: () => void;
}) {
    const { t } = useT();
    const form = useForm({
        definition_id: definition.definition_id,
        revision: old?.revision ?? 0,
        entry: {
            period_start: old?.period_start ?? definition.starts,
            period_end: old?.period_end ?? '',
            observed_on: old?.observed_on ?? '',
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
                        disabled={!!old}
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
                        disabled={!!old}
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
        ['unit', 'Unit'],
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
                                value={form.data.definition[key]}
                                required
                                onChange={(e) => change(key, e.target.value)}
                            />
                        )}
                    </label>
                ))}
            </div>
            <div className="dir-form-row">
                <Combobox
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
                <Combobox
                    label={t('Measurement kind')}
                    value={form.data.definition.measurement_kind}
                    options={[
                        { value: 'scalar', label: t('Value') },
                        { value: 'ratio', label: t('Percentage ratio') },
                    ]}
                    onChange={(v) => change('measurement_kind', v)}
                />
            </div>
            <label className="dir-field">
                {t('Measurement method')}
                <textarea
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
    view,
}: {
    detail: Detail;
    base: string;
    view: View;
}) {
    const { t } = useT();
    const fmt = useFormat();
    const [action, setAction] = useState<
        'revise' | 'decide' | 'checkin' | null
    >(null);
    const [entry, setEntry] = useState<{
        kind: 'decide' | 'correct';
        entry: Checkin;
    } | null>(null);
    const form = useForm({ revision: detail.revision });
    const path = base + '/' + detail.id;
    const close = () => {
        setAction(null);
        setEntry(null);
    };
    const pages = (kind: 'history' | 'checkin', page: number, last: number) => (
        <div className="dir-row-actions">
            <Button
                disabled={page <= 1}
                onClick={() =>
                    router.get(
                        base,
                        {
                            view,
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
                            view,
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
        <div className="dir-stack">
            <div className="dir-row-actions">
                <Link
                    className="v-button v-secondary v-size-md"
                    href={base + '?view=' + view}
                >
                    <ArrowLeft size={16} />
                    {t('Back to objectives')}
                </Link>
                <State value={detail.status} />
            </div>
            <Panel
                title={
                    <>
                        {detail.title}{' '}
                        <small>
                            · {t('Version')} {detail.revision}
                        </small>
                    </>
                }
                description={[
                    t(scopeKeys[detail.scope] ?? detail.scope),
                    detail.subject,
                    t(pillarKeys[detail.pillar] ?? detail.pillar),
                    detail.parent_title,
                ]
                    .filter(Boolean)
                    .join(' · ')}
                actions={
                    <div className="dir-row-actions">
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
                                onClick={() => form.post(path + '/submit')}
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
                <div className="dir-form-row">
                    <div>
                        <small>{t('Baseline')}</small>
                        <strong>
                            {detail.baseline} {detail.unit}
                        </strong>
                    </div>
                    <div>
                        <small>{t('Target')}</small>
                        <strong>
                            {detail.target} {detail.unit}
                        </strong>
                    </div>
                    <div>
                        <small>{t('Period')}</small>
                        <strong>
                            {fmt.date(detail.starts)} – {fmt.date(detail.ends)}
                        </strong>
                    </div>
                </div>
                <p>{detail.method}</p>
                {detail.reason && (
                    <p>
                        {t('Reason')}: {detail.reason}
                    </p>
                )}
                <Errors errors={form.errors} />
                {action === 'revise' && (
                    <RevisionForm
                        base={path + '/revise'}
                        detail={detail}
                        onCancel={close}
                    />
                )}
                {action === 'decide' && (
                    <Decision
                        base={path + '/decide'}
                        revision={detail.revision}
                        onCancel={close}
                    />
                )}
            </Panel>
            {detail.validated_definition && (
                <Panel
                    title={t('Validated definition')}
                    description={
                        detail.validated_definition.title +
                        ' · ' +
                        t('Version') +
                        ' ' +
                        detail.validated_definition.revision
                    }
                    actions={
                        <>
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
                        </>
                    }
                >
                    <p>
                        {t('Target')}: {detail.validated_definition.target}{' '}
                        {detail.validated_definition.unit} ·{' '}
                        {fmt.date(detail.validated_definition.starts)} –{' '}
                        {fmt.date(detail.validated_definition.ends)}
                    </p>
                    {action === 'checkin' && (
                        <CheckinForm
                            base={path + '/checkins'}
                            definition={detail.validated_definition}
                            onCancel={close}
                        />
                    )}
                </Panel>
            )}
            <Panel
                title={t('Check-ins')}
                description={t(
                    'Reviewed evidence does not change the strategic indicator automatically.',
                )}
            >
                {detail.checkins.length === 0 && (
                    <p>{t('No check-ins yet.')}</p>
                )}
                {detail.checkins.map((item, index) => (
                    <div className="dir-stack objective-entry" key={item.id}>
                        <div className="dir-row-actions">
                            <State value={item.status} />
                            <span>
                                {fmt.date(item.period_start)} –{' '}
                                {fmt.date(item.period_end)}
                            </span>
                            <strong>
                                {item.kind === 'ratio'
                                    ? item.numerator + ' / ' + item.denominator
                                    : item.value}{' '}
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
                            {detail.can_checkin &&
                                item.status !== 'submitted' &&
                                (index === 0 ||
                                    detail.checkins[index - 1].period_start !==
                                        item.period_start ||
                                    detail.checkins[index - 1].period_end !==
                                        item.period_end) &&
                                detail.checkin_page === 1 && (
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
                        {entry?.entry.id === item.id &&
                            (entry.kind === 'decide' ? (
                                <Decision
                                    base={
                                        base.replace(
                                            '/contributions',
                                            '/contribution-checkins',
                                        ) +
                                        '/' +
                                        item.id +
                                        '/decide'
                                    }
                                    onCancel={close}
                                />
                            ) : (
                                <CheckinForm
                                    base={path + '/checkins'}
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
}: {
    organization: { name: string; slug: string };
    view: View;
    items: Summary[];
    total: number;
    page: number;
    search: string;
    detail: Detail | null;
}) {
    const { t } = useT();
    const base = '/work/' + organization.slug + '/strategy/contributions';
    const fmt = useFormat();
    return (
        <div className="dir-root dir-stack">
            <Head
                title={t('Strategic objectives') + ' — ' + organization.name}
            />
            {detail ? (
                <DetailView
                    key={detail.id + ':' + detail.revision}
                    detail={detail}
                    base={base}
                    view={view}
                />
            ) : (
                <>
                    <Panel
                        title={
                            <>
                                <Target size={19} /> {t('Strategic objectives')}
                            </>
                        }
                        description={t(
                            'Follow your objectives and validate contributions.',
                        )}
                        actions={
                            <HelpTip label={t('About evidence')}>
                                {t(
                                    'Reviewed evidence does not change the strategic indicator automatically.',
                                )}
                            </HelpTip>
                        }
                    />
                    <div
                        className="dir-row-actions"
                        role="group"
                        aria-label={t('Objective views')}
                    >
                        {(
                            [
                                {
                                    key: 'mine',
                                    label: 'My objectives',
                                    icon: Target,
                                },
                                {
                                    key: 'queue',
                                    label: 'To validate',
                                    icon: CheckCircle2,
                                },
                                {
                                    key: 'all',
                                    label: 'All authorised',
                                    icon: Workflow,
                                },
                            ] as const
                        ).map((v) => (
                            <Button
                                key={v.key}
                                aria-pressed={view === v.key}
                                variant={
                                    view === v.key ? 'primary' : 'secondary'
                                }
                                onClick={() =>
                                    router.get(base, { view: v.key })
                                }
                            >
                                <v.icon size={16} />
                                {t(v.label)}
                            </Button>
                        ))}
                    </div>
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
                        onQueryChange={(q) =>
                            router.get(
                                base,
                                { view, page: q.page, search: q.search },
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
                                        className="dt-link"
                                        onClick={() =>
                                            router.get(base, {
                                                view,
                                                open: r.id,
                                            })
                                        }
                                    >
                                        {r.title}
                                    </button>
                                ),
                            },
                            {
                                key: 'subject',
                                label: t('Scope'),
                                value: (r) =>
                                    r.subject ??
                                    t(scopeKeys[r.scope] ?? r.scope),
                                sortable: false,
                            },
                            {
                                key: 'pillar',
                                label: t('Pillar'),
                                value: (r) =>
                                    t(pillarKeys[r.pillar] ?? r.pillar),
                                sortable: false,
                            },
                            {
                                key: 'target',
                                label: t('Target'),
                                value: (r) => r.target + ' ' + r.unit,
                                sortable: false,
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                value: (r) =>
                                    t(statusKeys[r.status] ?? r.status),
                                render: (r) => <State value={r.status} />,
                                sortable: false,
                            },
                            {
                                key: 'ends',
                                label: t('Due date'),
                                value: (r) => fmt.date(r.ends),
                                sortable: false,
                            },
                        ]}
                    />
                </>
            )}
        </div>
    );
}
