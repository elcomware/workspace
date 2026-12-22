import { Button } from '@/components/v11/Button';
import { CheckboxField, Combobox } from '@/components/v11/Controls';
import { DataTable } from '@/components/v11/DataTable';
import { DateField } from '@/components/v11/DateField';
import { HelpTip } from '@/components/v11/HelpTip';
import { useFormat } from '@/lib/format';
import { msg, useT } from '@/lib/i18n';
import { AlertCircle, Users } from 'lucide-react';
import { useEffect, useState } from 'react';

type Scope = 'organization' | 'individual' | 'team' | 'unit';
type Option = { id: number; name: string };
type Source = 'recorded_manager' | 'team_lead' | 'unit_head' | 'unresolved';
type Subject = {
    employee_id: number;
    name: string;
    unit_id: number | null;
    manager_id: number | null;
    manager_source: Source;
    peer_id: null;
};
type Preview = {
    subjects: Subject[];
    reviewers: { employee_id: number; name: string }[];
    options: Record<Exclude<Scope, 'organization'>, Option[]>;
};

const scopes: { value: Scope; label: string }[] = [
    { value: 'organization', label: msg('Organisation') },
    { value: 'individual', label: msg('Individual') },
    { value: 'team', label: msg('Team') },
    { value: 'unit', label: msg('Unit') },
];
const sources: Record<Source, string> = {
    recorded_manager: msg('Recorded manager'),
    team_lead: msg('Team lead'),
    unit_head: msg('Unit head'),
    unresolved: msg('Unresolved'),
};

export function RosterPreview({
    base,
    today,
    onBack,
}: {
    base: string;
    today: string;
    onBack: () => void;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [date, setDate] = useState(today);
    const [scope, setScope] = useState<Scope>('organization');
    const [subject, setSubject] = useState('');
    const [descendants, setDescendants] = useState(false);
    const [retry, setRetry] = useState(0);
    const [result, setResult] = useState<{
        key: string;
        preview: Preview | null;
    } | null>(null);
    const [catalogue, setCatalogue] = useState<{
        base: string;
        date: string;
        options: Preview['options'];
    } | null>(null);

    const params = new URLSearchParams({ date, scope });
    if (scope !== 'organization' && subject) params.set('subject_id', subject);
    if (scope === 'unit' && descendants) params.set('include_descendants', '1');
    const query = params.toString();
    const key = `${base}?${query}`;
    const complete = !!date && (scope === 'organization' || !!subject);
    const preview = result?.key === key ? result.preview : null;
    const failed = complete && result?.key === key && result.preview === null;
    const options =
        catalogue?.base === base && catalogue.date === date
            ? catalogue.options
            : null;
    const ready = complete && preview !== null;

    useEffect(() => {
        if (!complete) return;
        const request = new AbortController();
        fetch(`${base}/review-roster?${query}`, {
            signal: request.signal,
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            credentials: 'same-origin',
        })
            .then(async (response) => {
                if (!response.ok) throw new Error('Roster request failed');
                const data: Preview = await response.json();
                if (request.signal.aborted) return;
                setResult({ key, preview: data });
                setCatalogue({ base, date, options: data.options });
            })
            .catch(() => {
                if (!request.signal.aborted) setResult({ key, preview: null });
            });
        return () => request.abort();
    }, [base, complete, date, key, query, retry]);

    const reviewerNames = new Map(
        preview?.reviewers.map((person) => [person.employee_id, person.name]),
    );
    const unitNames = new Map(
        preview?.options.unit.map((unit) => [unit.id, unit.name]),
    );
    const rows = (preview?.subjects ?? []).map((person) => ({
        ...person,
        id: person.employee_id,
        unit: unitNames.get(person.unit_id ?? 0) ?? '—',
        manager: reviewerNames.get(person.manager_id ?? 0) ?? '',
    }));
    const unresolved = rows.filter(
        (person) => person.manager_id === null,
    ).length;
    const changeDate = (next: string) => {
        if (next === date) return;
        setResult(null);
        setCatalogue(null);
        setDate(next);
        setScope('organization');
        setSubject('');
        setDescendants(false);
    };

    return (
        <div className="review-roster suite">
            <div className="suite-head">
                <div className="suite-row">
                    <h3>{t('Roster preview')}</h3>
                    <HelpTip
                        label={t('Roster preview')}
                        ariaLabel={t('Help with :setting settings', {
                            setting: t('Roster preview'),
                        })}
                    >
                        {t(
                            'Preview the colleagues and proposed managers. Nothing is assigned until a review is opened. Choose peers explicitly.',
                        )}
                    </HelpTip>
                </div>
                <Button onClick={onBack}>{t('Cancel')}</Button>
            </div>
            <div className="rev-overview">
                <section className="suite-card" aria-label={t('Scope')}>
                    <div className="rev-grid">
                        <label>
                            {t('Date')}
                            <DateField
                                name="roster_date"
                                label={t('Date')}
                                emptyLabel={t('Select date')}
                                value={date}
                                required
                                onChange={changeDate}
                            />
                        </label>
                        <label>
                            {t('Scope')}
                            <Combobox
                                label={t('Scope')}
                                value={scope}
                                options={scopes.map((choice) => ({
                                    value: choice.value,
                                    label: t(choice.label),
                                }))}
                                disabled={!options}
                                onChange={(next) => {
                                    setResult(null);
                                    setScope(next as Scope);
                                    setSubject('');
                                    setDescendants(false);
                                }}
                            />
                        </label>
                        {scope !== 'organization' && (
                            <label>
                                {t(
                                    scopes.find(
                                        (choice) => choice.value === scope,
                                    )!.label,
                                )}
                                <Combobox
                                    label={t(
                                        scopes.find(
                                            (choice) => choice.value === scope,
                                        )!.label,
                                    )}
                                    placeholder={t('Choose')}
                                    options={(options?.[scope] ?? []).map(
                                        (option) => ({
                                            value: option.id,
                                            label: option.name,
                                        }),
                                    )}
                                    value={subject}
                                    onChange={(next) => {
                                        if (next === subject) return;
                                        setResult(null);
                                        setSubject(next);
                                    }}
                                />
                            </label>
                        )}
                        {scope === 'unit' && (
                            <CheckboxField
                                checked={descendants}
                                onChange={(next) => {
                                    setResult(null);
                                    setDescendants(next);
                                }}
                                label={t('Include subunits')}
                            />
                        )}
                    </div>
                </section>
                <section className="suite" aria-label={t('Review scope')}>
                    <div className="suite-stats">
                        <div>
                            <small>
                                <Users size={16} /> {t('Colleagues in scope')}
                            </small>
                            <strong>
                                {ready ? formatter.number(rows.length) : '—'}
                            </strong>
                        </div>
                        <div>
                            <small>
                                <AlertCircle size={16} />{' '}
                                {t('Manager to confirm')}
                            </small>
                            <strong>
                                {ready ? formatter.number(unresolved) : '—'}
                            </strong>
                        </div>
                    </div>
                    {date && date !== today && (
                        <p className="suite-muted">
                            {t(
                                'Historical reporting lines are not available. Confirm reviewers before launch.',
                            )}
                        </p>
                    )}
                </section>
            </div>
            {!complete && (
                <p className="suite-card">{t('Choose the review scope.')}</p>
            )}
            {complete && !ready && !failed && (
                <p role="status" className="suite-card">
                    {t('Loading…')}
                </p>
            )}
            {failed && (
                <div className="suite-card suite-row" role="alert">
                    {t('Could not load the review roster.')}
                    <Button
                        onClick={() => {
                            setResult(null);
                            setRetry((value) => value + 1);
                        }}
                    >
                        {t('Try again')}
                    </Button>
                </div>
            )}
            {ready && (
                <section data-roster-state="ready">
                    <DataTable
                        key={key}
                        id="performance-review-roster"
                        rows={rows}
                        title={t('Proposed reviewers')}
                        empty={t('No colleagues in this scope')}
                        columns={[
                            {
                                key: 'person',
                                label: t('Colleague'),
                                value: (person) => person.name,
                                phone: 'title',
                            },
                            {
                                key: 'unit',
                                label: t('Unit'),
                                value: (person) => person.unit,
                                filter: true,
                                phone: 'meta',
                            },
                            {
                                key: 'manager',
                                label: t('Suggested manager'),
                                value: (person) =>
                                    person.manager || t('Unresolved'),
                                phone: 'meta',
                            },
                            {
                                key: 'source',
                                label: t('Source'),
                                value: (person) =>
                                    t(sources[person.manager_source]),
                                filter: true,
                                phone: 'meta',
                                render: (person) => (
                                    <span className="suite-pill">
                                        {t(sources[person.manager_source])}
                                    </span>
                                ),
                            },
                        ]}
                    />
                </section>
            )}
        </div>
    );
}
