import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    Plus,
    Trash2,
    UsersRound,
    GitBranch,
    Target,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import '@Modules/Strategy/resources/css/strategy.css';
import '@Modules/Strategy/resources/css/b4w-premium.css';

const pillars = ['people', 'process', 'purpose'] as const;
type Pillar = (typeof pillars)[number];
const pillarIcons = { people: UsersRound, process: GitBranch, purpose: Target };
const labels = { people: 'B4W People', process: 'Process', purpose: 'Purpose' };
const domains = {
    strategic: 'Strategic domain',
    business: 'Business domain',
    operations: 'Operations',
};
const functions = {
    governance: 'Governance',
    direction: 'Direction',
    management: 'Management',
    operations: 'Operations',
};
type Pin = {
    indicator: string;
    objectiveTitle: string | null;
    label: string;
    objective: string;
    anchor: string;
    baseline: string;
    target: string;
    direction: string;
    unit: string;
    method: string;
    stamp: string | null;
};
type Leaf = {
    indicator: string;
    weight: string;
    domain: string;
    function: string;
    pin: Pin;
};
type Element = {
    key: string;
    label: { en: string; fr: string };
    weight: string;
    leaves: Leaf[];
};
type Rules = Record<Pillar, Element[]>;
type ServerElement = Omit<Element, 'weight' | 'leaves'> & {
    weight: number;
    leaves: (Omit<Leaf, 'weight'> & { weight: number })[];
};
type Candidate = { indicator: string; pin: Pin };
type Props = {
    organization: { slug: string };
    plan: { id: string; name: string };
    year: number;
    current: { id: string; revision: number; hasPolicy: boolean } | null;
    anchors: { id: string; label: string }[];
    rules: Record<Pillar, ServerElement[]>;
};
function ppm(value: string, fr: boolean): number | null {
    const m = /^(\d{1,3})(?:\.(\d{1,4}))?$/.exec(
        fr ? value.trim().replace(',', '.') : value.trim(),
    );
    if (!m) return null;
    const n = Number(m[1]) * 10000 + Number((m[2] ?? '').padEnd(4, '0'));
    return n > 0 && n <= 1000000 ? n : null;
}
function displayWeight(n: number, fr: boolean) {
    return String(n / 10000).replace('.', fr ? ',' : '.');
}
function sum(items: { weight: string }[], fr: boolean) {
    return items.reduce((n, item) => n + (ppm(item.weight, fr) ?? 0), 0);
}

export default function CompanyRules(props: Props) {
    return (
        <RulesScreen
            key={[
                props.organization.slug,
                props.plan.id,
                props.year,
                props.current?.id,
            ].join(':')}
            {...props}
        />
    );
}
function RulesScreen({
    organization,
    plan,
    year,
    current,
    anchors,
    rules,
}: Props) {
    const { t } = useT();
    const fmt = useFormat();
    const fr = fmt.locale.toLowerCase().startsWith('fr');
    const [draft, setDraft] = useState<Rules>(() => ({
        people: [],
        process: [],
        purpose: [],
        ...Object.fromEntries(
            pillars.map((p) => [
                p,
                rules[p].map((e) => ({
                    ...e,
                    weight: displayWeight(e.weight, fr),
                    leaves: e.leaves.map((l) => ({
                        ...l,
                        weight: displayWeight(l.weight, fr),
                    })),
                })),
            ]),
        ),
    }));
    const [pillar, setPillar] = useState<Pillar>('people');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const lock = useRef(false);
    const errorRef = useRef<HTMLParagraphElement>(null);
    const base =
        '/work/' +
        encodeURIComponent(organization.slug) +
        '/strategy/b4w/company/' +
        plan.id;
    const back = base + '?year=' + year + '&preview=1';
    const selected = new Set(
        pillars.flatMap((p) =>
            draft[p].flatMap((e) => e.leaves.map((l) => l.indicator)),
        ),
    );
    const covered = new Set(
        pillars.flatMap((p) =>
            draft[p].flatMap((e) => e.leaves.map((l) => l.pin.anchor)),
        ),
    );
    const validPillar = (p: Pillar) =>
        draft[p].length > 0 &&
        sum(draft[p], fr) === 1000000 &&
        draft[p].every(
            (e) =>
                e.label.en.trim() &&
                e.label.fr.trim() &&
                ppm(e.weight, fr) !== null &&
                e.leaves.length > 0 &&
                sum(e.leaves, fr) === 1000000 &&
                e.leaves.every(
                    (l) =>
                        ppm(l.weight, fr) !== null &&
                        l.domain in domains &&
                        l.function in functions,
                ),
        );
    const patch = (p: Pillar, key: string, edit: (e: Element) => Element) =>
        setDraft((old) => ({
            ...old,
            [p]: old[p].map((e) => (e.key === key ? edit(e) : e)),
        }));
    const remove = (key: string) =>
        setDraft((old) => ({
            ...old,
            [pillar]: old[pillar].filter((e) => e.key !== key),
        }));
    const ready = pillars.every(validPillar);
    useEffect(() => {
        if (error) errorRef.current?.focus();
    }, [error]);
    async function save(event: FormEvent) {
        event.preventDefault();
        if (lock.current || !ready) return;
        lock.current = true;
        setBusy(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((p) => p.startsWith('XSRF-TOKEN='));
            const configuration = Object.fromEntries(
                pillars.map((p) => [
                    p,
                    draft[p].map((e) => ({
                        key: e.key,
                        label: e.label,
                        weight: ppm(e.weight, fr),
                        leaves: e.leaves.map((l) => ({
                            indicator: l.indicator,
                            weight: ppm(l.weight, fr),
                            domain: l.domain,
                            function: l.function,
                        })),
                    })),
                ]),
            );
            const pins = pillars.flatMap((p) =>
                draft[p].flatMap((e) =>
                    e.leaves.flatMap((l) =>
                        l.pin.stamp === null
                            ? []
                            : [{ indicator: l.indicator, stamp: l.pin.stamp }],
                    ),
                ),
            );
            const response = await fetch(base + '/rules', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify({
                    year,
                    previous: current?.id ?? null,
                    configuration,
                    pins,
                }),
            });
            if (response.status === 422) {
                const data = (await response.json()) as {
                    errors?: Record<string, string[]>;
                };
                setError(
                    Object.values(data.errors ?? {}).flat()[0] ??
                        t('Review the annual measurement rules.'),
                );
                return;
            }
            if (response.status !== 201) throw new Error();
            router.visit(back);
        } catch {
            setError(t('Unable to save. Try again.'));
        } finally {
            lock.current = false;
            setBusy(false);
        }
    }
    return (
        <div className="dir-root dir-stack b4w-company b4w-rules">
            <Head title={t('Edit measurement rules')} />
            <div className="dir-row-actions">
                <Link className="v-button v-secondary v-size-sm" href={back}>
                    <ChevronLeft size={15} aria-hidden />
                    {t('B4W company scorecard')}
                </Link>
            </div>
            <form onSubmit={save} className="dir-stack">
                <div className="b4w-rules-grid">
                    <Panel
                        title={t(
                            current ? 'Edit measurement rules' : 'Set up rules',
                        )}
                        description={plan.name + ' · ' + year}
                        actions={
                            <HelpTip label={t('Measurement rules')}>
                                {t(
                                    'Each pillar and each element must total 100%. Revisions preserve published results.',
                                )}
                            </HelpTip>
                        }
                    >
                        <div className="dir-stack">
                            <div className="b4w-rule-tabs">
                                <TabList
                                    id="b4w-rule-pillars"
                                    label={t('Pillars')}
                                    attached
                                    value={pillar}
                                    items={pillars.map((p) => ({
                                        id: p,
                                        label: t(labels[p]),
                                        icon: pillarIcons[p],
                                        panelId: 'b4w-rule-panel',
                                    }))}
                                    onChange={setPillar}
                                />
                                <div
                                    className="b4w-rule-panel"
                                    role="tabpanel"
                                    id="b4w-rule-panel"
                                    aria-labelledby={
                                        'b4w-rule-pillars-tab-' + pillar
                                    }
                                >
                                    {draft[pillar].map((element, i) => (
                                        <section
                                            className="dir-well dir-stack b4w-rule-element"
                                            key={element.key}
                                        >
                                            <div className="dir-row-actions">
                                                <strong>
                                                    {t('Element :number', {
                                                        number: i + 1,
                                                    })}
                                                </strong>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    onClick={() =>
                                                        remove(element.key)
                                                    }
                                                >
                                                    <Trash2
                                                        size={14}
                                                        aria-hidden
                                                    />
                                                    {t('Remove')}
                                                </Button>
                                            </div>
                                            <div className="dir-form-row">
                                                <label className="dir-field">
                                                    {t('English label')}
                                                    <input
                                                        className="dir-input"
                                                        maxLength={120}
                                                        value={element.label.en}
                                                        onChange={(e) =>
                                                            patch(
                                                                pillar,
                                                                element.key,
                                                                (old) => ({
                                                                    ...old,
                                                                    label: {
                                                                        ...old.label,
                                                                        en: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                }),
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    {t('French label')}
                                                    <input
                                                        className="dir-input"
                                                        maxLength={120}
                                                        value={element.label.fr}
                                                        onChange={(e) =>
                                                            patch(
                                                                pillar,
                                                                element.key,
                                                                (old) => ({
                                                                    ...old,
                                                                    label: {
                                                                        ...old.label,
                                                                        fr: e
                                                                            .target
                                                                            .value,
                                                                    },
                                                                }),
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    {t('Element weight')} (%)
                                                    <input
                                                        className="dir-input"
                                                        maxLength={8}
                                                        inputMode="decimal"
                                                        value={element.weight}
                                                        onChange={(e) =>
                                                            patch(
                                                                pillar,
                                                                element.key,
                                                                (old) => ({
                                                                    ...old,
                                                                    weight: e
                                                                        .target
                                                                        .value,
                                                                }),
                                                            )
                                                        }
                                                    />
                                                </label>
                                            </div>
                                            {element.leaves.map((leaf) => (
                                                <LeafEditor
                                                    key={leaf.indicator}
                                                    leaf={leaf}
                                                    anchors={anchors}
                                                    pillar={pillar}
                                                    base={base}
                                                    year={year}
                                                    update={(change) =>
                                                        patch(
                                                            pillar,
                                                            element.key,
                                                            (old) => ({
                                                                ...old,
                                                                leaves: old.leaves.map(
                                                                    (l) =>
                                                                        l.indicator ===
                                                                        leaf.indicator
                                                                            ? change(
                                                                                  l,
                                                                              )
                                                                            : l,
                                                                ),
                                                            }),
                                                        )
                                                    }
                                                    remove={() =>
                                                        patch(
                                                            pillar,
                                                            element.key,
                                                            (old) => ({
                                                                ...old,
                                                                leaves: old.leaves.filter(
                                                                    (l) =>
                                                                        l.indicator !==
                                                                        leaf.indicator,
                                                                ),
                                                            }),
                                                        )
                                                    }
                                                />
                                            ))}
                                            <p className="dir-muted">
                                                {t('Indicator weights')}:{' '}
                                                {displayWeight(
                                                    sum(element.leaves, fr),
                                                    fr,
                                                )}
                                                %
                                            </p>
                                            <IndicatorPicker
                                                key={pillar + element.key}
                                                anchors={anchors}
                                                pillar={pillar}
                                                base={base}
                                                year={year}
                                                excluded={selected}
                                                onChoose={(c) =>
                                                    patch(
                                                        pillar,
                                                        element.key,
                                                        (old) => ({
                                                            ...old,
                                                            leaves: [
                                                                ...old.leaves,
                                                                {
                                                                    indicator:
                                                                        c.indicator,
                                                                    pin: c.pin,
                                                                    weight: '',
                                                                    domain: '',
                                                                    function:
                                                                        '',
                                                                },
                                                            ],
                                                        }),
                                                    )
                                                }
                                            />
                                        </section>
                                    ))}
                                    <Button
                                        type="button"
                                        size="sm"
                                        disabled={draft[pillar].length >= 100}
                                        onClick={() =>
                                            setDraft((old) => ({
                                                ...old,
                                                [pillar]: [
                                                    ...old[pillar],
                                                    {
                                                        key:
                                                            'element-' +
                                                            crypto.randomUUID(),
                                                        label: {
                                                            en: '',
                                                            fr: '',
                                                        },
                                                        weight: '',
                                                        leaves: [],
                                                    },
                                                ],
                                            }))
                                        }
                                    >
                                        <Plus size={15} aria-hidden />
                                        {t('Add element')}
                                    </Button>
                                </div>
                            </div>
                        </div>
                    </Panel>
                    <Panel
                        title={t('Annual plan coverage')}
                        description={t('Selected indicators')}
                    >
                        <div className="dir-stack-sm b4w-rule-checklist">
                            {pillars.map((p) => (
                                <Button
                                    key={p}
                                    size="sm"
                                    type="button"
                                    onClick={() => setPillar(p)}
                                >
                                    {t(labels[p])} ·{' '}
                                    {displayWeight(sum(draft[p], fr), fr)}%{' '}
                                    {validPillar(p) ? '✓' : ''}
                                </Button>
                            ))}
                            <div className="dir-well">
                                <strong>
                                    {
                                        anchors.filter((a) => covered.has(a.id))
                                            .length
                                    }{' '}
                                    / {anchors.length}
                                </strong>{' '}
                                {t('Annual plans')}
                            </div>
                            {anchors.map((a) => (
                                <div key={a.id}>
                                    {covered.has(a.id) ? '✓' : '○'} {a.label}
                                </div>
                            ))}
                            {current?.hasPolicy && (
                                <p className="dir-muted">
                                    {t(
                                        'Annual attainment thresholds are retained.',
                                    )}
                                </p>
                            )}
                            {!ready && anchors.length > 0 && (
                                <p className="dir-muted">
                                    {t(
                                        'Complete all three pillars before saving.',
                                    )}
                                </p>
                            )}
                            {!anchors.length && (
                                <p role="status">
                                    {t('Add an annual plan first.')}
                                </p>
                            )}
                            {error && (
                                <p ref={errorRef} tabIndex={-1} role="alert">
                                    {error}
                                </p>
                            )}
                            <Button
                                type="submit"
                                variant="primary"
                                loading={busy}
                                disabled={!ready || busy}
                            >
                                {t('Save new rules version')}
                            </Button>
                        </div>
                    </Panel>
                </div>
            </form>
        </div>
    );
}
type PickerProps = {
    anchors: Props['anchors'];
    pillar: Pillar;
    base: string;
    year: number;
    excluded: Set<string>;
    onChoose: (c: Candidate) => void;
    only?: string;
};
function IndicatorPicker({
    anchors,
    pillar,
    base,
    year,
    excluded,
    onChoose,
    only,
}: PickerProps) {
    const { t } = useT();
    const [anchor, setAnchor] = useState('');
    const [items, setItems] = useState<Candidate[]>([]);
    const [next, setNext] = useState<string | null>(null);
    const [choice, setChoice] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(false);
    const req = useRef<AbortController | null>(null);
    async function load(id: string, cursor?: string) {
        req.current?.abort();
        const controller = new AbortController();
        req.current = controller;
        setBusy(true);
        setError(false);
        try {
            const query = new URLSearchParams({
                year: String(year),
                anchor: id,
                pillar,
                ...(cursor ? { after: cursor } : {}),
            });
            const response = await fetch(base + '/rules/indicators?' + query, {
                signal: controller.signal,
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error();
            const data = (await response.json()) as {
                items: Candidate[];
                next: string | null;
            };
            if (controller.signal.aborted) return;
            setItems((old) => (cursor ? [...old, ...data.items] : data.items));
            setNext(data.next);
        } catch {
            if (!controller.signal.aborted) setError(true);
        } finally {
            if (!controller.signal.aborted) setBusy(false);
        }
    }
    useEffect(() => () => req.current?.abort(), []);
    const candidate = items.find((c) => c.indicator === choice);
    return (
        <div className="dir-stack-sm">
            <div className="dir-form-row">
                <div className="dir-field">
                    <span>{t('Annual plan')}</span>
                    <Combobox
                        label={t('Annual plan')}
                        value={anchor}
                        options={anchors.map((a) => ({
                            value: a.id,
                            label: a.label,
                        }))}
                        placeholder={t('Choose')}
                        onChange={(id) => {
                            setAnchor(id);
                            setChoice('');
                            setItems([]);
                            setNext(null);
                            void load(id);
                        }}
                    />
                </div>
                <div className="dir-field">
                    <span>{t('Indicator')}</span>
                    <Combobox
                        label={t('Indicator')}
                        value={choice}
                        options={items
                            .filter((c) => !only || c.indicator === only)
                            .map((c) => ({
                                value: c.indicator,
                                label:
                                    c.pin.label +
                                    ' · ' +
                                    (c.pin.objectiveTitle ??
                                        '#' + c.pin.objective) +
                                    ' · #' +
                                    c.indicator,
                                disabled: excluded.has(c.indicator),
                            }))}
                        placeholder={t('Choose')}
                        disabled={!anchor || busy}
                        onChange={setChoice}
                    />
                </div>
            </div>
            {next && (
                <Button
                    type="button"
                    size="sm"
                    disabled={busy}
                    onClick={() => void load(anchor, next)}
                >
                    {t('Load more')}
                </Button>
            )}
            {error && (
                <p role="alert">
                    {t('Unable to load. Try again.')}{' '}
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => void load(anchor)}
                    >
                        {t('Retry')}
                    </Button>
                </p>
            )}
            {candidate && !excluded.has(candidate.indicator) && (
                <div className="dir-well dir-stack-sm">
                    <PinDetails pin={candidate.pin} />
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => {
                            onChoose(candidate);
                            setChoice('');
                        }}
                    >
                        {t(
                            only
                                ? 'Use current indicator setup'
                                : 'Add indicator',
                        )}
                    </Button>
                </div>
            )}
        </div>
    );
}
function PinDetails({ pin }: { pin: Pin }) {
    const { t } = useT();
    const fmt = useFormat();
    const exact = (v: string) =>
        fmt.decimal(v.replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''));
    return (
        <div className="dir-stack-sm">
            <strong>{pin.label}</strong>
            <span className="dir-muted">
                {t('Objective')}: {pin.objectiveTitle ?? '#' + pin.objective} ·{' '}
                {t('Indicator')} #{pin.indicator}
            </span>
            <span>
                {t('Baseline')}: {exact(pin.baseline)} {pin.unit} ·{' '}
                {t('Target')}: {exact(pin.target)} {pin.unit}
            </span>
            <span className="dir-muted">
                {t(pin.direction)} · {t(pin.method)}
            </span>
        </div>
    );
}
function LeafEditor({
    leaf,
    anchors,
    pillar,
    base,
    year,
    update,
    remove,
}: {
    leaf: Leaf;
    anchors: Props['anchors'];
    pillar: Pillar;
    base: string;
    year: number;
    update: (fn: (l: Leaf) => Leaf) => void;
    remove: () => void;
}) {
    const { t } = useT();
    const [repin, setRepin] = useState(false);
    return (
        <div className="dir-stack-sm b4w-rule-leaf">
            <div className="dir-row-actions">
                <div className="dir-stack-sm">
                    <span className="dir-muted">
                        {t(
                            leaf.pin.stamp === null
                                ? 'Recorded indicator setup'
                                : 'Reviewed current setup',
                        )}
                    </span>
                    <PinDetails pin={leaf.pin} />
                </div>
                <Button type="button" size="sm" onClick={remove}>
                    <Trash2 size={14} aria-hidden />
                    {t('Remove')}
                </Button>
            </div>
            <div className="dir-form-row">
                <label className="dir-field">
                    {t('Indicator weight')} (%)
                    <input
                        className="dir-input"
                        inputMode="decimal"
                        maxLength={8}
                        value={leaf.weight}
                        onChange={(e) =>
                            update((l) => ({ ...l, weight: e.target.value }))
                        }
                    />
                </label>
                <div className="dir-field">
                    <span>{t('Domain')}</span>
                    <Combobox
                        label={t('Domain')}
                        value={leaf.domain}
                        options={Object.entries(domains).map(
                            ([value, label]) => ({
                                value,
                                label: t(label),
                            }),
                        )}
                        onChange={(domain) => update((l) => ({ ...l, domain }))}
                    />
                </div>
                <div className="dir-field">
                    <span>{t('Responsibility')}</span>
                    <Combobox
                        label={t('Responsibility')}
                        value={leaf.function}
                        options={Object.entries(functions).map(
                            ([value, label]) => ({
                                value,
                                label: t(label),
                            }),
                        )}
                        onChange={(f) => update((l) => ({ ...l, function: f }))}
                    />
                </div>
            </div>
            {leaf.pin.stamp === null && (
                <Button
                    type="button"
                    size="sm"
                    onClick={() => setRepin(!repin)}
                >
                    {t(repin ? 'Cancel' : 'Review current indicator setup')}
                </Button>
            )}
            {repin && (
                <IndicatorPicker
                    anchors={anchors}
                    pillar={pillar}
                    base={base}
                    year={year}
                    only={leaf.indicator}
                    excluded={new Set()}
                    onChoose={(c) => {
                        update((l) => ({ ...l, pin: c.pin }));
                        setRepin(false);
                    }}
                />
            )}
        </div>
    );
}
