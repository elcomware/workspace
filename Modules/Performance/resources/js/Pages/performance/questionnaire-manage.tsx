import { Button } from '@/components/design-system/Button';
import { CheckboxField, Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { Head, Link, useForm } from '@inertiajs/react';
import { ClipboardList } from 'lucide-react';
import { localized, type Localized } from './reviewTemplateTypes';
import './questionnaire-workbench.css';

type Scope = 'individual' | 'team' | 'unit' | 'organization';
type Input = {
    version_id: number | '';
    date: string;
    scope: Scope;
    subject_id: number | null;
    descendants: boolean;
    mode: 'individual' | 'collective' | 'both';
};
type Selection = {
    self_id?: number;
    manager_id?: number;
    peer_id?: number;
    override_reason?: string;
};
type Preview = {
    input: Input;
    fingerprint: string;
    previous: number | null;
    roles: { role: 'self' | 'manager' | 'peer' }[];
    reviewers: { employee_id: number; name: string }[];
    representatives: number[];
    targets: Record<
        string,
        { kind: string; name: string; manager_id: number | null }
    >;
};
type Props = {
    organization: { slug: string };
    today: string;
    versions: { id: number; name: Localized; version: number }[];
    cycles: {
        id: number;
        name: string;
        status: string;
        starts: string;
        ends: string;
    }[];
    options: Record<
        Exclude<Scope, 'organization'>,
        { id: number; name: string }[]
    >;
    preview: Preview | null;
    confirmed: { proposal_id: number; template_version_id: number } | null;
    selectedCycle: number | null;
    summary: {
        items: {
            launch_id: number;
            template_version_id: number;
            targets: number;
            assigned: number;
            submitted: number;
        }[];
        next: number | null;
    } | null;
};

function Confirm({ preview, base }: { preview: Preview; base: string }) {
    const { t } = useT();
    const form = useForm({
        ...preview.input,
        fingerprint: preview.fingerprint,
        previous: preview.previous,
        selections: Object.fromEntries(
            Object.entries(preview.targets).map(
                ([key, row]): [string, Selection] => [
                    key,
                    preview.roles.some((r) => r.role === 'manager') &&
                    row.manager_id
                        ? { manager_id: row.manager_id }
                        : {},
                ],
            ),
        ),
    });
    const update = (key: string, next: Selection) =>
        form.setData('selections', { ...form.data.selections, [key]: next });
    return (
        <Panel title={t('Confirm required reviewers')}>
            <form
                className="qw-stack qw-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(base + '/confirm');
                }}
            >
                {Object.entries(preview.targets).map(([key, row]) => {
                    const selection = form.data.selections[key] ?? {};
                    return (
                        <fieldset key={key} className="qw-question">
                            <legend>{row.name}</legend>
                            <div className="qw-fields">
                                {preview.roles.map(({ role }) => {
                                    if (
                                        role === 'self' &&
                                        row.kind === 'employee'
                                    )
                                        return (
                                            <p key={role}>
                                                {t(
                                                    'Self review uses the employee’s account.',
                                                )}
                                            </p>
                                        );
                                    const field =
                                        role === 'self'
                                            ? 'self_id'
                                            : role === 'manager'
                                              ? 'manager_id'
                                              : 'peer_id';
                                    const choices =
                                        role === 'self'
                                            ? preview.reviewers.filter((r) =>
                                                  preview.representatives.includes(
                                                      r.employee_id,
                                                  ),
                                              )
                                            : preview.reviewers;
                                    return (
                                        <div className="qw-field" key={role}>
                                            {t(
                                                role === 'self'
                                                    ? 'Group representative'
                                                    : role === 'manager'
                                                      ? 'Manager'
                                                      : 'Peer',
                                            )}
                                            <Combobox
                                                label={t(
                                                    role === 'self'
                                                        ? 'Group representative'
                                                        : role === 'manager'
                                                          ? 'Manager'
                                                          : 'Peer',
                                                )}
                                                required
                                                value={selection[field] ?? ''}
                                                placeholder={t(
                                                    'Choose a reviewer',
                                                )}
                                                onChange={(value) =>
                                                    update(key, {
                                                        ...selection,
                                                        [field]:
                                                            Number(value) ||
                                                            undefined,
                                                    })
                                                }
                                                options={choices.map((r) => ({
                                                    value: r.employee_id,
                                                    label: r.name,
                                                }))}
                                            />
                                        </div>
                                    );
                                })}
                                {selection.manager_id &&
                                    selection.manager_id !== row.manager_id && (
                                        <label>
                                            {t('Manager override reason')}
                                            <input
                                                required
                                                maxLength={500}
                                                value={
                                                    selection.override_reason ??
                                                    ''
                                                }
                                                onChange={(e) =>
                                                    update(key, {
                                                        ...selection,
                                                        override_reason:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </label>
                                    )}
                            </div>
                        </fieldset>
                    );
                })}
                <Errors errors={form.errors} />
                <Button
                    variant="primary"
                    type="submit"
                    disabled={form.processing}
                >
                    {t('Confirm questionnaire roster')}
                </Button>
            </form>
        </Panel>
    );
}

function Errors({ errors }: { errors: Record<string, string> }) {
    return (
        <>
            {Object.entries(errors).map(([key, message]) => (
                <p role="alert" key={key}>
                    {message}
                </p>
            ))}
        </>
    );
}

export default function QuestionnaireManage({
    organization,
    today,
    versions,
    cycles,
    options,
    preview,
    confirmed,
    selectedCycle,
    summary,
}: Props) {
    const { t, locale } = useT();
    const base =
        '/work/' + organization.slug + '/performance/questionnaires/manage';
    const roster = useForm<Input>(
        preview?.input ?? {
            version_id: versions[0]?.id ?? '',
            date: today,
            scope: 'individual',
            subject_id: null,
            descendants: false,
            mode: 'individual',
        },
    );
    const cycle = useForm({ name: '', starts: today, ends: today });
    const launch = useForm({
        cycle_id: '',
        proposal: confirmed?.proposal_id ?? 0,
        version_id: confirmed?.template_version_id ?? 0,
    });
    return (
        <div className="qw-stack" data-workspace="people">
            <Head title={t('Questionnaire cycles')} />
            <header className="qw-head">
                <span className="v-icon-tile">
                    <ClipboardList size={22} aria-hidden="true" />
                </span>
                <h1>{t('Questionnaire cycles')}</h1>
                <Link
                    href={base + '/development-matrix'}
                    className="v-button v-secondary v-size-sm"
                >
                    {t('Development matrix')}
                </Link>
            </header>
            <div className="qw-grid">
                <Panel title={t('Preview questionnaire roster')}>
                    <form
                        className="qw-form qw-stack"
                        onSubmit={(e) => {
                            e.preventDefault();
                            roster.transform((data) => ({
                                ...data,
                                descendants: data.descendants ? 1 : 0,
                            }));
                            roster.get(base, { preserveState: false });
                        }}
                    >
                        <div className="qw-fields">
                            <div className="qw-field">
                                {t('Published questionnaire')}
                                <Combobox
                                    label={t('Published questionnaire')}
                                    required
                                    value={roster.data.version_id}
                                    placeholder={t('Choose a template')}
                                    onChange={(value) =>
                                        roster.setData(
                                            'version_id',
                                            Number(value) || '',
                                        )
                                    }
                                    options={versions.map((v) => ({
                                        value: v.id,
                                        label:
                                            localized(v.name, locale) +
                                            ' · ' +
                                            v.version,
                                    }))}
                                />
                            </div>
                            <div className="qw-field">
                                <span className="qw-label">
                                    {t('Roster date')}{' '}
                                    <HelpTip label={t('Roster date')}>
                                        {t(
                                            'The roster date sets the cohort. Reviewers must have current access.',
                                        )}
                                    </HelpTip>
                                </span>
                                <DateField
                                    label={t('Roster date')}
                                    required
                                    value={roster.data.date}
                                    onChange={(value) =>
                                        roster.setData('date', value)
                                    }
                                />
                            </div>
                            <div className="qw-field">
                                {t('Scope')}
                                <Combobox
                                    label={t('Scope')}
                                    value={roster.data.scope}
                                    onChange={(value) => {
                                        const scope = value as Scope;
                                        roster.setData({
                                            ...roster.data,
                                            scope,
                                            subject_id: null,
                                            descendants: false,
                                            mode:
                                                scope === 'individual'
                                                    ? 'individual'
                                                    : roster.data.mode,
                                        });
                                    }}
                                    options={[
                                        {
                                            value: 'individual',
                                            label: t('Individual'),
                                        },
                                        { value: 'team', label: t('Team') },
                                        {
                                            value: 'unit',
                                            label: t('Business unit'),
                                        },
                                        {
                                            value: 'organization',
                                            label: t('Organisation'),
                                        },
                                    ]}
                                />
                            </div>
                            {roster.data.scope !== 'organization' && (
                                <div className="qw-field">
                                    {t('Review subject')}
                                    <Combobox
                                        label={t('Review subject')}
                                        required
                                        value={roster.data.subject_id ?? ''}
                                        placeholder={t('Choose a subject')}
                                        onChange={(value) =>
                                            roster.setData(
                                                'subject_id',
                                                Number(value) || null,
                                            )
                                        }
                                        options={(
                                            options[roster.data.scope] ?? []
                                        ).map((x) => ({
                                            value: x.id,
                                            label: x.name,
                                        }))}
                                    />
                                </div>
                            )}
                            {roster.data.scope !== 'individual' && (
                                <div className="qw-field">
                                    <span className="qw-label">
                                        {t('Evaluation type')}{' '}
                                        <HelpTip label={t('Evaluation type')}>
                                            {t(
                                                'Collective reviews assess the group separately from each person.',
                                            )}
                                        </HelpTip>
                                    </span>
                                    <Combobox
                                        label={t('Evaluation type')}
                                        value={roster.data.mode}
                                        onChange={(value) =>
                                            roster.setData(
                                                'mode',
                                                value as Input['mode'],
                                            )
                                        }
                                        options={[
                                            {
                                                value: 'individual',
                                                label: t('Individual'),
                                            },
                                            {
                                                value: 'collective',
                                                label: t('Collective'),
                                            },
                                            {
                                                value: 'both',
                                                label: t(
                                                    'Individual and collective',
                                                ),
                                            },
                                        ]}
                                    />
                                </div>
                            )}
                        </div>
                        {roster.data.scope === 'unit' && (
                            <CheckboxField
                                label={t('Include descendant units')}
                                checked={roster.data.descendants}
                                onChange={(value) =>
                                    roster.setData('descendants', value)
                                }
                            />
                        )}
                        <Errors errors={roster.errors} />
                        <Button
                            type="submit"
                            disabled={roster.processing || !versions.length}
                        >
                            {t('Preview roster')}
                        </Button>
                        {!versions.length && (
                            <Link
                                className="qw-link"
                                href={
                                    base.split('/questionnaires')[0] +
                                    '/templates'
                                }
                            >
                                {t('Review templates')}
                            </Link>
                        )}
                    </form>
                </Panel>
                <Panel title={t('Create questionnaire cycle')}>
                    <form
                        className="qw-form qw-stack"
                        onSubmit={(e) => {
                            e.preventDefault();
                            cycle.post(base + '/cycles');
                        }}
                    >
                        <label>
                            {t('Cycle name')}
                            <input
                                required
                                maxLength={120}
                                value={cycle.data.name}
                                onChange={(e) =>
                                    cycle.setData('name', e.target.value)
                                }
                            />
                        </label>
                        <div className="qw-fields">
                            <div className="qw-field">
                                {t('Start date')}
                                <DateField
                                    label={t('Start date')}
                                    required
                                    value={cycle.data.starts}
                                    onChange={(value) =>
                                        cycle.setData('starts', value)
                                    }
                                />
                            </div>
                            <div className="qw-field">
                                {t('End date')}
                                <DateField
                                    label={t('End date')}
                                    required
                                    value={cycle.data.ends}
                                    onChange={(value) =>
                                        cycle.setData('ends', value)
                                    }
                                />
                            </div>
                        </div>
                        <Errors errors={cycle.errors} />
                        <Button type="submit" disabled={cycle.processing}>
                            {t('Create cycle')}
                        </Button>
                    </form>
                </Panel>
            </div>
            {preview && (
                <Confirm
                    preview={preview}
                    base={base}
                    key={preview.fingerprint}
                />
            )}
            {confirmed && (
                <Panel title={t('Launch confirmed questionnaire')}>
                    <form
                        className="qw-form qw-stack"
                        onSubmit={(e) => {
                            e.preventDefault();
                            launch.transform((data) => ({
                                ...data,
                                proposal: confirmed.proposal_id,
                                version_id: confirmed.template_version_id,
                            }));
                            launch.post(base + '/launch');
                        }}
                    >
                        <div className="qw-field">
                            {t('Open cycle')}
                            <Combobox
                                label={t('Open cycle')}
                                required
                                value={launch.data.cycle_id}
                                placeholder={t('Choose a cycle')}
                                onChange={(value) =>
                                    launch.setData('cycle_id', value)
                                }
                                options={cycles
                                    .filter(
                                        (c) =>
                                            c.status === 'open' &&
                                            c.starts.slice(0, 10) <= today &&
                                            c.ends.slice(0, 10) >= today,
                                    )
                                    .map((c) => ({
                                        value: c.id,
                                        label: c.name,
                                    }))}
                            />
                        </div>
                        <Errors errors={launch.errors} />
                        <Button
                            variant="primary"
                            type="submit"
                            disabled={launch.processing}
                        >
                            {t('Launch questionnaire')}
                        </Button>
                    </form>
                </Panel>
            )}
            <Panel title={t('Questionnaire launch progress')}>
                <ul className="qw-rows">
                    {cycles.map((c) => (
                        <li key={c.id}>
                            <Link
                                href={base + '?cycle=' + c.id}
                                aria-current={
                                    c.id === selectedCycle ? 'page' : undefined
                                }
                            >
                                {c.name}
                            </Link>
                            <span>
                                {t(c.status === 'open' ? 'Open' : 'Closed')}
                            </span>
                        </li>
                    ))}
                </ul>
                {summary && (
                    <>
                        <Link
                            className="qw-link"
                            href={base + '/assignments?cycle=' + selectedCycle}
                        >
                            {t('Questionnaire assignments')}
                        </Link>
                        <Link
                            className="qw-link"
                            href={base + '/moderation?cycle=' + selectedCycle}
                        >
                            {t('Moderate questionnaires')}
                        </Link>
                        <ul className="qw-rows">
                            {summary.items.map((row) => (
                                <li key={row.launch_id}>
                                    <span>
                                        {t('Launch')} #{row.launch_id}
                                    </span>
                                    <span>
                                        {t(
                                            ':submitted of :assigned submitted',
                                            {
                                                submitted: row.submitted,
                                                assigned: row.assigned,
                                            },
                                        )}
                                    </span>
                                </li>
                            ))}
                        </ul>
                        {summary.next && (
                            <Link
                                className="qw-link"
                                href={
                                    base +
                                    '?cycle=' +
                                    selectedCycle +
                                    '&after=' +
                                    summary.next
                                }
                            >
                                {t('Next page')}
                            </Link>
                        )}
                    </>
                )}
            </Panel>
        </div>
    );
}
